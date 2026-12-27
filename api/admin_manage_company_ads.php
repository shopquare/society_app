<?php
// /society_app/api/admin_manage_company_ads.php

require_once __DIR__ . '/../includes/api_bootstrap.php';
require_once __DIR__ . '/../includes/saas_guard.php';

initApi(['GET', 'POST']);
requireApiAuth([1, 2]);
requireApiPermission('ads.manage');

$societyId = (int)($_SESSION['society_id'] ?? 0);
$isPlatform = function_exists('isPlatformSuperAdmin') && isPlatformSuperAdmin();
if (!$isPlatform) {
    requireSocietyFeature($conn, $societyId, 'company_ads', 'Company & Brand Advertisements');
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    try {
        $search = trim((string)($_GET['search'] ?? ''));
        $status = trim((string)($_GET['status'] ?? ''));
        $category = trim((string)($_GET['category'] ?? ''));
        $filterSociety = trim((string)($_GET['society_id'] ?? 'all'));

        $whereScope = "(a.society_id = :society_id OR a.society_id IS NULL)";
        $scopeParams = [':society_id' => $societyId];
        if ($isPlatform) {
            if ($filterSociety === 'global') {
                $whereScope = "a.society_id IS NULL";
                $scopeParams = [];
            } elseif ($filterSociety === 'global_free') {
                $whereScope = "a.society_id IS NULL AND a.target_plan_tier = 'free'";
                $scopeParams = [];
            } elseif ($filterSociety === 'global_paid') {
                $whereScope = "a.society_id IS NULL AND a.target_plan_tier = 'paid'";
                $scopeParams = [];
            } elseif ($filterSociety !== '' && $filterSociety !== 'all' && ctype_digit($filterSociety) && (int)$filterSociety > 0) {
                $whereScope = "a.society_id = :filter_society_id";
                $scopeParams = [':filter_society_id' => (int)$filterSociety];
            } else {
                $whereScope = "1=1";
                $scopeParams = [];
            }
        } else {
            $subCtx = getSocietySubscriptionContext($conn, $societyId);
            $socPlanTier = (($subCtx['plan_slug'] ?? 'free') === 'free') ? 'free' : 'paid';
            $whereScope = "(a.society_id = :society_id OR (a.society_id IS NULL AND (a.target_plan_tier = 'all' OR a.target_plan_tier = :plan_tier)))";
            $scopeParams = [':society_id' => $societyId, ':plan_tier' => $socPlanTier];
        }

        $query = "SELECT a.*,
                         s.society_name,
                         s.society_code,
                         CASE 
                             WHEN a.end_date < CURDATE() THEN 'Expired'
                             WHEN a.start_date > CURDATE() AND a.status = 'Active' THEN 'Scheduled'
                             ELSE a.status
                         END AS calculated_status
                  FROM sms_advertisements a
                  LEFT JOIN sms_societies s ON a.society_id = s.id
                  WHERE {$whereScope}";
        
        $params = $scopeParams;

        if ($search !== '') {
            $query .= " AND (a.company_name LIKE :s1 OR a.advertiser_name LIKE :s2 OR a.headline LIKE :s3 OR a.body_text LIKE :s4)";
            $term = '%' . $search . '%';
            $params[':s1'] = $term;
            $params[':s2'] = $term;
            $params[':s3'] = $term;
            $params[':s4'] = $term;
        }

        if ($category !== '' && $category !== 'all') {
            $query .= " AND a.category = :category";
            $params[':category'] = $category;
        }

        if ($status !== '' && $status !== 'all') {
            if ($status === 'Expired') {
                $query .= " AND (a.end_date < CURDATE() OR a.status = 'Expired')";
            } elseif ($status === 'Scheduled') {
                $query .= " AND (a.start_date > CURDATE() AND a.status = 'Active')";
            } else {
                $query .= " AND a.status = :status AND a.end_date >= CURDATE()";
                $params[':status'] = $status;
            }
        }

        $query .= " ORDER BY a.priority DESC, a.created_at DESC";

        $stmt = $conn->prepare($query);
        $stmt->execute($params);
        $ads = $stmt->fetchAll();

        foreach ($ads as &$ad) {
            $impressions = (int)($ad['impressions_count'] ?? 0);
            $clicks = (int)($ad['clicks_count'] ?? 0);
            $ad['ctr'] = $impressions > 0 ? round(($clicks / $impressions) * 100, 2) : 0.0;
            
            $ad['logo_url'] = !empty($ad['company_logo_path']) 
                ? appBasePath() . '/uploads/ads/' . ltrim($ad['company_logo_path'], '/') 
                : null;
            $ad['banner_url'] = !empty($ad['banner_image_path']) 
                ? appBasePath() . '/uploads/ads/' . ltrim($ad['banner_image_path'], '/') 
                : null;
        }
        unset($ad);

        // 2. Metrics & KPI Summary
        $metricStmt = $conn->prepare(
            "SELECT 
                COUNT(*) AS total_ads,
                SUM(CASE WHEN a.status = 'Active' AND a.start_date <= CURDATE() AND a.end_date >= CURDATE() THEN 1 ELSE 0 END) AS active_campaigns,
                SUM(CASE WHEN a.status = 'Active' AND a.start_date > CURDATE() THEN 1 ELSE 0 END) AS scheduled_campaigns,
                SUM(CASE WHEN a.end_date < CURDATE() OR a.status = 'Expired' THEN 1 ELSE 0 END) AS expired_campaigns,
                COALESCE(SUM(a.impressions_count), 0) AS total_impressions,
                COALESCE(SUM(a.clicks_count), 0) AS total_clicks
             FROM sms_advertisements a
             WHERE {$whereScope}"
        );
        $metricStmt->execute($scopeParams);
        $metrics = $metricStmt->fetch() ?: [
            'total_ads' => 0,
            'active_campaigns' => 0,
            'scheduled_campaigns' => 0,
            'expired_campaigns' => 0,
            'total_impressions' => 0,
            'total_clicks' => 0
        ];

        $totImp = (int)$metrics['total_impressions'];
        $totClk = (int)$metrics['total_clicks'];
        $metrics['avg_ctr'] = $totImp > 0 ? round(($totClk / $totImp) * 100, 2) : 0.0;

        // Revenue from verified ad payments
        if ($isPlatform) {
            if ($filterSociety !== '' && $filterSociety !== 'all' && !in_array($filterSociety, ['global', 'global_free', 'global_paid'], true) && ctype_digit($filterSociety) && (int)$filterSociety > 0) {
                $revStmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total_rev FROM sms_advertisement_payments WHERE society_id = :sid AND payment_status = 'Approved'");
                $revStmt->execute([':sid' => (int)$filterSociety]);
            } else {
                $revStmt = $conn->query("SELECT COALESCE(SUM(amount), 0) AS total_rev FROM sms_advertisement_payments WHERE payment_status = 'Approved'");
            }
        } else {
            $revStmt = $conn->prepare("SELECT COALESCE(SUM(amount), 0) AS total_rev FROM sms_advertisement_payments WHERE society_id = :sid AND payment_status = 'Approved'");
            $revStmt->execute([':sid' => $societyId]);
        }
        $metrics['revenue'] = (float)($revStmt->fetchColumn() ?: 0.0);

        // 3. Packages (Platform sees Global + Society packages; Society Admin sees Global + own Society packages)
        if ($isPlatform) {
            $pkgStmt = $conn->query(
                "SELECT p.*, s.society_name
                 FROM sms_advertisement_packages p
                 LEFT JOIN sms_societies s ON s.id = p.society_id
                 ORDER BY (p.society_id IS NULL) DESC, p.price ASC, p.id ASC"
            );
        } else {
            $pkgStmt = $conn->prepare(
                "SELECT p.*, s.society_name
                 FROM sms_advertisement_packages p
                 LEFT JOIN sms_societies s ON s.id = p.society_id
                 WHERE p.society_id IS NULL OR p.society_id = :sid
                 ORDER BY (p.society_id IS NULL) ASC, p.price ASC, p.id ASC"
            );
            $pkgStmt->execute([':sid' => $societyId]);
        }
        $packages = $pkgStmt->fetchAll();

        // 4. Resident "Advertise With Us" toggle & contact settings
        if ($isPlatform) {
            $resAdStmt = $conn->query("SELECT COALESCE(platform_allow_resident_ads, 1) AS allow_resident_ads, platform_ad_contact_name AS ad_contact_name, platform_ad_contact_phone AS ad_contact_phone, platform_ad_contact_email AS ad_contact_email, platform_ad_upi_id AS ad_upi_id FROM sms_ad_settings ORDER BY id ASC LIMIT 1");
            $residentAdSettings = $resAdStmt->fetch() ?: [
                'allow_resident_ads' => 1, 'ad_contact_name' => '', 'ad_contact_phone' => '', 'ad_contact_email' => '', 'ad_upi_id' => ''
            ];
        } else {
            $resAdStmt = $conn->prepare("SELECT COALESCE(allow_resident_ads, 1) AS allow_resident_ads, ad_contact_name, ad_contact_phone, ad_contact_email, ad_upi_id FROM sms_ad_settings WHERE society_id = :sid LIMIT 1");
            $resAdStmt->execute([':sid' => $societyId]);
            $residentAdSettings = $resAdStmt->fetch() ?: [
                'allow_resident_ads' => 1, 'ad_contact_name' => '', 'ad_contact_phone' => '', 'ad_contact_email' => '', 'ad_upi_id' => ''
            ];
        }

        $societies = [];
        if ($isPlatform) {
            $socStmt = $conn->query(
                "SELECT s.id, s.society_name, s.society_code,
                        COALESCE(p.plan_slug, 'free') AS plan_slug,
                        COALESCE(p.plan_name, 'Free Community') AS plan_name,
                        CASE WHEN COALESCE(p.plan_slug, 'free') = 'free' THEN 'free' ELSE 'paid' END AS plan_tier
                 FROM sms_societies s
                 LEFT JOIN sms_society_subscriptions sub ON sub.society_id = s.id
                 LEFT JOIN sms_subscription_plans p ON p.id = sub.plan_id
                 ORDER BY s.society_name ASC"
            );
            $societies = $socStmt->fetchAll();
        }

        jsonSuccess([
            'ads' => $ads,
            'metrics' => $metrics,
            'packages' => $packages,
            'resident_ad_settings' => $residentAdSettings,
            'is_platform' => $isPlatform,
            'societies' => $societies
        ]);
    } catch (Throwable $e) {
        logAndFail($e, 'Unable to load company advertisements.');
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Check if multipart form data or json
    $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
    $isMultipart = str_contains($contentType, 'multipart/form-data');

    $postData = $isMultipart ? $_POST : getJsonInput();
    requireValidCsrfToken($postData['csrf_token'] ?? '');

    $action = trim((string)($postData['action'] ?? ''));

    if ($action === 'create' || $action === 'update') {
        $adId = (int)($postData['ad_id'] ?? 0);
        $companyName = trim((string)($postData['company_name'] ?? ''));
        $headline = trim((string)($postData['headline'] ?? ''));
        $bodyText = trim((string)($postData['body_text'] ?? ''));
        $targetUrl = trim((string)($postData['target_url'] ?? ''));
        $contactPhone = trim((string)($postData['contact_phone'] ?? ''));
        $category = trim((string)($postData['category'] ?? 'Food'));
        $offerBadge = trim((string)($postData['offer_badge'] ?? ''));
        $ctaText = trim((string)($postData['cta_text'] ?? 'View Offer')) ?: 'View Offer';
        $startDate = trim((string)($postData['start_date'] ?? date('Y-m-d')));
        $endDate = trim((string)($postData['end_date'] ?? date('Y-m-d', strtotime('+30 days'))));
        $targetAudience = trim((string)($postData['target_audience'] ?? 'all'));
        $priority = max(1, min(10, (int)($postData['priority'] ?? 5)));
        $status = trim((string)($postData['status'] ?? 'Active'));

        // Handle placements array or comma string
        $displayLocations = 'dashboard_banner,below_welcome,carousel,offers_deals';
        if (isset($postData['display_locations'])) {
            if (is_array($postData['display_locations'])) {
                $displayLocations = implode(',', array_map('trim', $postData['display_locations']));
            } elseif (is_string($postData['display_locations'])) {
                $displayLocations = trim($postData['display_locations']);
            }
        }

        if ($companyName === '') {
            jsonError('Company Name is required.', 400);
        }
        if ($headline === '') {
            jsonError('Advertisement Title / Headline is required.', 400);
        }
        if ($targetUrl !== '') {
            $urlScheme = strtolower((string)(parse_url($targetUrl, PHP_URL_SCHEME) ?? ''));
            if (!filter_var($targetUrl, FILTER_VALIDATE_URL) || !in_array($urlScheme, ['http', 'https'], true)) {
                jsonError('Please provide a valid advertisement URL starting with http:// or https://.', 400);
            }
        }
        if ($startDate > $endDate) {
            jsonError('Campaign End Date cannot be earlier than Start Date.', 400);
        }

        // Target society resolution: Platform Super Admin can target Global (all/free/paid) or any society
        $targetSocietyId = $societyId;
        $targetPlanTier = 'all';
        if ($isPlatform) {
            $rawTargetSoc = trim((string)($postData['target_society_id'] ?? 'global'));
            if ($rawTargetSoc === 'global_free') {
                $targetSocietyId = null;
                $targetPlanTier = 'free';
            } elseif ($rawTargetSoc === 'global_paid') {
                $targetSocietyId = null;
                $targetPlanTier = 'paid';
            } elseif ($rawTargetSoc === '' || $rawTargetSoc === '0' || $rawTargetSoc === 'global') {
                $targetSocietyId = null;
                $targetPlanTier = 'all';
            } elseif (ctype_digit($rawTargetSoc) && (int)$rawTargetSoc > 0) {
                $targetSocietyId = (int)$rawTargetSoc;
                $targetPlanTier = 'all';
                $socChk = $conn->prepare("SELECT id FROM sms_societies WHERE id = :id LIMIT 1");
                $socChk->execute([':id' => $targetSocietyId]);
                if (!$socChk->fetch()) {
                    jsonError('Selected target society does not exist.', 400);
                }
            } else {
                jsonError('Invalid target society selected.', 400);
            }
        }

        $validCategories = ['Food', 'Grocery', 'Shopping', 'Healthcare', 'Education', 'Services', 'Real_Estate', 'Automotive', 'Entertainment', 'Other'];
        if (!in_array($category, $validCategories, true)) {
            $category = 'Other';
        }

        $validStatuses = ['Draft', 'Active', 'Paused', 'Expired'];
        if (!in_array($status, $validStatuses, true)) {
            $status = 'Active';
        }

        // File uploads handling
        $logoPath = null;
        $bannerPath = null;

        $uploadDir = dirname(__DIR__) . '/uploads/ads';
        if (!is_dir($uploadDir . '/logos')) {
            @mkdir($uploadDir . '/logos', 0755, true);
        }
        if (!is_dir($uploadDir . '/banners')) {
            @mkdir($uploadDir . '/banners', 0755, true);
        }

        // C5: Reject SVG uploads (allow raster images only)
        $allowedMimes = ['image/jpeg', 'image/png', 'image/webp'];

        // 1. Process Logo
        if (!empty($_FILES['company_logo']['tmp_name'])) {
            $logoFile = $_FILES['company_logo'];
            if ($logoFile['error'] === UPLOAD_ERR_OK) {
                if ($logoFile['size'] > 5 * 1024 * 1024) {
                    jsonError('Company logo size exceeds 5 MB limit.', 400);
                }
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $logoFile['tmp_name']);
                finfo_close($finfo);

                if (!in_array($mime, $allowedMimes, true)) {
                    jsonError('Invalid logo file format. Permitted formats: JPEG, PNG, WebP.', 400);
                }

                $ext = match ($mime) {
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => 'jpg'
                };
                $safeName = 'logos/logo_' . bin2hex(random_bytes(8)) . '.' . $ext;
                if (move_uploaded_file($logoFile['tmp_name'], $uploadDir . '/' . $safeName)) {
                    $logoPath = $safeName;
                }
            }
        }

        // 2. Process Banner Image
        if (!empty($_FILES['banner_image']['tmp_name'])) {
            $bannerFile = $_FILES['banner_image'];
            if ($bannerFile['error'] === UPLOAD_ERR_OK) {
                if ($bannerFile['size'] > 10 * 1024 * 1024) {
                    jsonError('Banner image size exceeds 10 MB limit.', 400);
                }
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = finfo_file($finfo, $bannerFile['tmp_name']);
                finfo_close($finfo);

                if (!in_array($mime, $allowedMimes, true)) {
                    jsonError('Invalid banner image format. Permitted formats: JPEG, PNG, WebP.', 400);
                }

                $ext = match ($mime) {
                    'image/png' => 'png',
                    'image/webp' => 'webp',
                    default => 'jpg'
                };
                $safeName = 'banners/banner_' . bin2hex(random_bytes(8)) . '.' . $ext;
                if (move_uploaded_file($bannerFile['tmp_name'], $uploadDir . '/' . $safeName)) {
                    $bannerPath = $safeName;
                }
            }
        }

        if ($action === 'create') {
            $insertStmt = $conn->prepare(
                "INSERT INTO sms_advertisements (
                    society_id, advertiser_name, company_name, company_logo_path, user_id, ad_type,
                    headline, body_text, banner_image_path, target_url, contact_phone, category,
                    offer_badge, cta_text, display_locations, target_audience, target_plan_tier, priority,
                    start_date, end_date, status
                ) VALUES (
                    :society_id, :adv_name, :comp_name, :logo, :uid, 'Company_Sponsored',
                    :headline, :body_text, :banner, :url, :phone, :category,
                    :badge, :cta, :locations, :audience, :plan_tier, :priority,
                    :start_date, :end_date, :status
                )"
            );
            $insertStmt->execute([
                ':society_id' => $targetSocietyId,
                ':adv_name' => $companyName,
                ':comp_name' => $companyName,
                ':logo' => $logoPath,
                ':uid' => (int)$_SESSION['user_id'],
                ':headline' => $headline,
                ':body_text' => $bodyText,
                ':banner' => $bannerPath,
                ':url' => $targetUrl,
                ':phone' => $contactPhone,
                ':category' => $category,
                ':badge' => $offerBadge,
                ':cta' => $ctaText,
                ':locations' => $displayLocations,
                ':audience' => $targetAudience,
                ':plan_tier' => $targetPlanTier,
                ':priority' => $priority,
                ':start_date' => $startDate,
                ':end_date' => $endDate,
                ':status' => $status
            ]);
            $newId = (int)$conn->lastInsertId();

            if (function_exists('logAudit')) {
                $auditSid = (int)($targetSocietyId ?? $societyId);
                logAudit($conn, $auditSid, (int)$_SESSION['user_id'], 'CREATE_COMPANY_AD', 'advertisement', $newId, "Created advertisement #{$newId} for '{$companyName}'");
            }

            jsonSuccess([
                'message' => "Advertisement for {$companyName} created successfully!",
                'ad_id' => $newId
            ]);
        } else {
            // Update
            if ($adId <= 0) {
                jsonError('Invalid advertisement ID.', 400);
            }

            // Platform Super Admins may edit any society's or global ads; society admins only their own
            if ($isPlatform) {
                $chk = $conn->prepare("SELECT * FROM sms_advertisements WHERE id = :id LIMIT 1");
                $chk->execute([':id' => $adId]);
            } else {
                $chk = $conn->prepare("SELECT * FROM sms_advertisements WHERE id = :id AND society_id = :sid LIMIT 1");
                $chk->execute([':id' => $adId, ':sid' => $societyId]);
            }
            $existing = $chk->fetch();
            if (!$existing) {
                jsonError('Advertisement not found or unauthorized.', 404);
            }

            $finalLogo = $logoPath ?? $existing['company_logo_path'];
            $finalBanner = $bannerPath ?? $existing['banner_image_path'];

            $upSql = $isPlatform
                ? "UPDATE sms_advertisements SET
                    society_id = :target_sid,
                    target_plan_tier = :plan_tier,
                    advertiser_name = :adv_name,
                    company_name = :comp_name,
                    company_logo_path = :logo,
                    headline = :headline,
                    body_text = :body_text,
                    banner_image_path = :banner,
                    target_url = :url,
                    contact_phone = :phone,
                    category = :category,
                    offer_badge = :badge,
                    cta_text = :cta,
                    display_locations = :locations,
                    target_audience = :audience,
                    priority = :priority,
                    start_date = :start_date,
                    end_date = :end_date,
                    status = :status
                 WHERE id = :id"
                : "UPDATE sms_advertisements SET
                    advertiser_name = :adv_name,
                    company_name = :comp_name,
                    company_logo_path = :logo,
                    headline = :headline,
                    body_text = :body_text,
                    banner_image_path = :banner,
                    target_url = :url,
                    contact_phone = :phone,
                    category = :category,
                    offer_badge = :badge,
                    cta_text = :cta,
                    display_locations = :locations,
                    target_audience = :audience,
                    priority = :priority,
                    start_date = :start_date,
                    end_date = :end_date,
                    status = :status
                 WHERE id = :id AND society_id = :sid";

            $upParams = [
                ':adv_name' => $companyName,
                ':comp_name' => $companyName,
                ':logo' => $finalLogo,
                ':headline' => $headline,
                ':body_text' => $bodyText,
                ':banner' => $finalBanner,
                ':url' => $targetUrl,
                ':phone' => $contactPhone,
                ':category' => $category,
                ':badge' => $offerBadge,
                ':cta' => $ctaText,
                ':locations' => $displayLocations,
                ':audience' => $targetAudience,
                ':priority' => $priority,
                ':start_date' => $startDate,
                ':end_date' => $endDate,
                ':status' => $status,
                ':id' => $adId,
            ];
            if ($isPlatform) {
                $upParams[':target_sid'] = $targetSocietyId;
                $upParams[':plan_tier'] = $targetPlanTier;
            } else {
                $upParams[':sid'] = $societyId;
            }

            $upStmt = $conn->prepare($upSql);
            $upStmt->execute($upParams);

            if (function_exists('logAudit')) {
                $auditSid = (int)($targetSocietyId ?? $societyId);
                logAudit($conn, $auditSid, (int)$_SESSION['user_id'], 'UPDATE_COMPANY_AD', 'advertisement', $adId, "Updated advertisement #{$adId} for '{$companyName}'");
            }

            jsonSuccess(['message' => "Advertisement #{$adId} updated successfully!"]);
        }
    } elseif ($action === 'toggle_status') {
        $adId = (int)($postData['ad_id'] ?? 0);
        $newStatus = trim((string)($postData['new_status'] ?? 'Active'));

        if ($adId <= 0 || !in_array($newStatus, ['Active', 'Paused', 'Draft'], true)) {
            jsonError('Invalid advertisement ID or status specified.', 400);
        }

        if ($isPlatform) {
            $chk = $conn->prepare("SELECT id, society_id FROM sms_advertisements WHERE id = :id LIMIT 1");
            $chk->execute([':id' => $adId]);
        } else {
            $chk = $conn->prepare("SELECT id, society_id FROM sms_advertisements WHERE id = :id AND society_id = :sid LIMIT 1");
            $chk->execute([':id' => $adId, ':sid' => $societyId]);
        }
        $row = $chk->fetch();
        if (!$row) {
            jsonError('Advertisement not found in your society.', 404);
        }

        $upSql = $isPlatform
            ? "UPDATE sms_advertisements SET status = :st WHERE id = :id"
            : "UPDATE sms_advertisements SET status = :st WHERE id = :id AND society_id = :sid";
        $stmt = $conn->prepare($upSql);
        $upParams = [':st' => $newStatus, ':id' => $adId];
        if (!$isPlatform) {
            $upParams[':sid'] = $societyId;
        }
        $stmt->execute($upParams);

        if (function_exists('logAudit')) {
            $auditSid = (int)($row['society_id'] ?? $societyId);
            logAudit($conn, $auditSid, (int)$_SESSION['user_id'], 'TOGGLE_AD_STATUS', 'advertisement', $adId, "Changed ad #{$adId} status to {$newStatus}");
        }

        jsonSuccess(['message' => "Campaign status updated to {$newStatus}."]);
    } elseif ($action === 'delete') {
        $adId = (int)($postData['ad_id'] ?? 0);
        if ($adId <= 0) {
            jsonError('Invalid advertisement ID.', 400);
        }

        if ($isPlatform) {
            $stmt = $conn->prepare("DELETE FROM sms_advertisements WHERE id = :id");
            $stmt->execute([':id' => $adId]);
        } else {
            $stmt = $conn->prepare("DELETE FROM sms_advertisements WHERE id = :id AND society_id = :sid");
            $stmt->execute([':id' => $adId, ':sid' => $societyId]);
        }
        if ($stmt->rowCount() === 0) {
            jsonError('Advertisement not found in your society.', 404);
        }

        if (function_exists('logAudit')) {
            logAudit($conn, $societyId, (int)$_SESSION['user_id'], 'DELETE_COMPANY_AD', 'advertisement', $adId, "Deleted ad #{$adId}");
        }

        jsonSuccess(['message' => 'Advertisement removed successfully.']);
    } elseif ($action === 'save_package') {
        $pkgId = (int)($postData['package_id'] ?? 0);
        $name = mb_substr(trim((string)($postData['package_name'] ?? '')), 0, 100);
        $days = (int)($postData['duration_days'] ?? 7);
        $price = (float)($postData['price'] ?? 0.0);
        $desc = mb_substr(trim((string)($postData['description'] ?? '')), 0, 255);
        $isActive = isset($postData['is_active']) ? (!empty($postData['is_active']) ? 1 : 0) : 1;

        if ($name === '' || $days <= 0 || $price < 0) {
            jsonError('Please provide valid package name, positive duration days, and price.', 400);
        }

        // Global packages (society_id IS NULL) are strictly Developer-only; Society Admins manage only their own society_id
        $targetPkgSocId = null;
        if ($isPlatform) {
            $reqSoc = trim((string)($postData['society_id'] ?? 'global'));
            if ($reqSoc !== '' && $reqSoc !== 'global' && ctype_digit($reqSoc) && (int)$reqSoc > 0) {
                $targetPkgSocId = (int)$reqSoc;
            }
        } else {
            $targetPkgSocId = $societyId;
        }

        if ($pkgId > 0) {
            $chk = $conn->prepare("SELECT id, society_id FROM sms_advertisement_packages WHERE id = :id LIMIT 1");
            $chk->execute([':id' => $pkgId]);
            $existing = $chk->fetch();
            if (!$existing) {
                jsonError('Package not found.', 404);
            }
            if (!isPlatformSuperAdmin() && ((int)($existing['society_id'] ?? 0) !== $societyId || $existing['society_id'] === null)) {
                jsonError('Only Platform Super Administrators can modify global advertising packages.', 403);
            }
            $stmt = $conn->prepare("UPDATE sms_advertisement_packages SET society_id = :sid, package_name = :name, duration_days = :days, price = :price, description = :desc, is_active = :act WHERE id = :id");
            $stmt->execute([':sid' => $targetPkgSocId, ':name' => $name, ':days' => $days, ':price' => $price, ':desc' => $desc, ':act' => $isActive, ':id' => $pkgId]);
            $msg = 'Advertising package updated successfully.';
        } else {
            if (!isPlatformSuperAdmin() && $targetPkgSocId === null) {
                jsonError('Only Platform Super Administrators can create global advertising packages.', 403);
            }
            $stmt = $conn->prepare("INSERT INTO sms_advertisement_packages (society_id, package_name, duration_days, price, description, is_active) VALUES (:sid, :name, :days, :price, :desc, :act)");
            $stmt->execute([':sid' => $targetPkgSocId, ':name' => $name, ':days' => $days, ':price' => $price, ':desc' => $desc, ':act' => $isActive]);
            $msg = 'New advertising package created successfully.';
        }

        if (function_exists('logAudit')) {
            logAudit($conn, (int)($targetPkgSocId ?? $societyId), (int)$_SESSION['user_id'], 'SAVE_AD_PACKAGE', 'advertisement_package', $pkgId ?: (int)$conn->lastInsertId(), "Saved ad package '{$name}'");
        }
        jsonSuccess(['message' => $msg]);
    } elseif ($action === 'toggle_package') {
        $pkgId = (int)($postData['package_id'] ?? 0);
        $isActive = !empty($postData['is_active']) ? 1 : 0;
        if ($pkgId <= 0) jsonError('Invalid package ID.', 400);
        $chk = $conn->prepare("SELECT id, society_id FROM sms_advertisement_packages WHERE id = :id LIMIT 1");
        $chk->execute([':id' => $pkgId]);
        $existing = $chk->fetch();
        if (!$existing) jsonError('Package not found.', 404);
        if (!$isPlatform && ((int)($existing['society_id'] ?? 0) !== $societyId || $existing['society_id'] === null)) {
            jsonError('Forbidden: You can only manage your own society packages.', 403);
        }
        $conn->prepare("UPDATE sms_advertisement_packages SET is_active = :act WHERE id = :id")->execute([':act' => $isActive, ':id' => $pkgId]);
        jsonSuccess(['message' => $isActive ? 'Package activated.' : 'Package deactivated.']);
    } elseif ($action === 'delete_package') {
        $pkgId = (int)($postData['package_id'] ?? 0);
        if ($pkgId <= 0) jsonError('Invalid package ID.', 400);
        $chk = $conn->prepare("SELECT id, society_id FROM sms_advertisement_packages WHERE id = :id LIMIT 1");
        $chk->execute([':id' => $pkgId]);
        $existing = $chk->fetch();
        if (!$existing) jsonError('Package not found.', 404);
        if (!$isPlatform && ((int)($existing['society_id'] ?? 0) !== $societyId || $existing['society_id'] === null)) {
            jsonError('Forbidden: You can only delete your own society packages.', 403);
        }
        $conn->prepare("DELETE FROM sms_advertisement_packages WHERE id = :id")->execute([':id' => $pkgId]);
        jsonSuccess(['message' => 'Advertising package deleted.']);
    } elseif ($action === 'save_resident_ad_settings') {
        $allowResAds = !empty($postData['allow_resident_ads']) ? 1 : 0;
        $cName = mb_substr(trim((string)($postData['ad_contact_name'] ?? '')), 0, 120);
        $cPhone = mb_substr(trim((string)($postData['ad_contact_phone'] ?? '')), 0, 30);
        $cEmail = mb_substr(trim((string)($postData['ad_contact_email'] ?? '')), 0, 150);
        $upiId = mb_substr(trim((string)($postData['ad_upi_id'] ?? '')), 0, 120);
        if ($cEmail !== '' && !filter_var($cEmail, FILTER_VALIDATE_EMAIL)) {
            jsonError('Please enter a valid contact email address.', 400);
        }
        if ($isPlatform) {
            $primarySid = (int)($conn->query("SELECT id FROM sms_societies ORDER BY id ASC LIMIT 1")->fetchColumn() ?: 1);
            $conn->prepare(
                "INSERT INTO sms_ad_settings (society_id, ads_enabled, allow_resident_ads, platform_allow_resident_ads, platform_ad_contact_name, platform_ad_contact_phone, platform_ad_contact_email, platform_ad_upi_id)
                 VALUES (:sid, 0, 1, :en, :cn, :cp, :ce, :upi)
                 ON DUPLICATE KEY UPDATE
                 platform_allow_resident_ads = VALUES(platform_allow_resident_ads),
                 platform_ad_contact_name = VALUES(platform_ad_contact_name),
                 platform_ad_contact_phone = VALUES(platform_ad_contact_phone),
                 platform_ad_contact_email = VALUES(platform_ad_contact_email),
                 platform_ad_upi_id = VALUES(platform_ad_upi_id)"
            )->execute([':sid' => $primarySid, ':en' => $allowResAds, ':cn' => $cName ?: null, ':cp' => $cPhone ?: null, ':ce' => $cEmail ?: null, ':upi' => $upiId ?: null]);
            if (function_exists('logAudit')) {
                logAudit($conn, $societyId, (int)$_SESSION['user_id'], 'PLATFORM_RES_AD_SETTINGS', 'ad_settings', $primarySid, "Updated platform Advertise With Us (enabled={$allowResAds})");
            }
        } else {
            $conn->prepare(
                "INSERT INTO sms_ad_settings (society_id, ads_enabled, allow_resident_ads, ad_contact_name, ad_contact_phone, ad_contact_email, ad_upi_id)
                 VALUES (:sid, 1, :en, :cn, :cp, :ce, :upi)
                 ON DUPLICATE KEY UPDATE
                 allow_resident_ads = VALUES(allow_resident_ads),
                 ad_contact_name = VALUES(ad_contact_name),
                 ad_contact_phone = VALUES(ad_contact_phone),
                 ad_contact_email = VALUES(ad_contact_email),
                 ad_upi_id = VALUES(ad_upi_id)"
            )->execute([':sid' => $societyId, ':en' => $allowResAds, ':cn' => $cName ?: null, ':cp' => $cPhone ?: null, ':ce' => $cEmail ?: null, ':upi' => $upiId ?: null]);
            if (function_exists('logAudit')) {
                logAudit($conn, $societyId, (int)$_SESSION['user_id'], 'SOCIETY_RES_AD_SETTINGS', 'ad_settings', $societyId, "Updated society Advertise With Us (enabled={$allowResAds})");
            }
        }
        jsonSuccess(['message' => 'Advertise With Us & contact settings saved successfully.']);
    } else {
        jsonError('Unsupported or invalid action requested.', 400);
    }
}
