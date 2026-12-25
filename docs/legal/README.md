# SecureGate (Nexaquare) — Legal & Society Onboarding Templates (India / DPDP Act 2023)

This folder contains ready-to-use legal and compliance templates for onboarding residential housing societies (Co-operative Housing Societies / RWAs / Apartment Associations) onto **SecureGate** by **Nexaquare**.

> [!IMPORTANT]
> These templates are drafted to align with **India's Digital Personal Data Protection Act, 2023 (DPDP Act)** and SecureGate's actual system architecture. Have a qualified Indian corporate/cyber lawyer review and finalize these templates before executing commercial agreements.

---

## Document Pack

| # | Document | Purpose | When Required |
| :--- | :--- | :--- | :--- |
| 1 | [**SaaS Subscription & Service Agreement**](./SAAS_SUBSCRIPTION_AGREEMENT.md) | Commercial terms, plan scope, Free-tier ads disclosure, Razorpay direct-to-society payment disclaimer, Gate/SOS liability limits, SLA, and termination. | Every society (signed PDF for annual/enterprise, or click-wrap acceptance at `/register-society`). |
| 2 | [**Data Processing Agreement (DPDP Act 2023)**](./DATA_PROCESSING_AGREEMENT_DPDP.md) | Defines Society as **Data Fiduciary** and Nexaquare as **Data Processor** for Resident PII, Visitor Photos, and Tenant KYC (`Lease`, `PAN`, `Aadhaar`). | Mandatory for every onboarded society under DPDP Act compliance. |
| 3 | [**Mutual Non-Disclosure Agreement (NDA)**](./MUTUAL_NDA.md) | Protects confidential pricing, society bylaws/directories, guard shift logs, and Nexaquare proprietary architecture. | Recommended for large societies, gated townships, or custom enterprise terms. |
| 4 | [**Managing Committee (MC) Resolution & Authorization**](./SOCIETY_MC_RESOLUTION_AND_AUTHORIZATION.md) | Official letterhead resolution appointing the Society's Super Admin and authorizing SecureGate adoption. | Collected from the Society before activating paid/live society workspaces. |
| 5 | [**Resident & Visitor DPDP Privacy Notice**](./RESIDENT_VISITOR_DPDP_PRIVACY_NOTICE.md) | Plain-language notice for the society entrance gate & notice board under Section 5 of the DPDP Act, 2023. | Displayed by the Society at the main gate and shared with residents. |

---

## Quick Onboarding Checklist (Society Admin & Nexaquare)
1. Collect signed **MC Resolution & Authorization Letter** + Society Registration Certificate + PAN/GSTIN (if applicable).
2. Execute **SaaS Subscription Agreement** + **Data Processing Agreement (DPDP Act 2023)** (+ **Mutual NDA** if requested).
3. Society displays the **Resident & Visitor DPDP Privacy Notice** at the gate / notice board.
4. Create Society workspace via `/register-society`, configure Buildings/Units, Gates, Guards, and Razorpay keys (if collecting maintenance online).
