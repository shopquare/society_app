# DATA PROCESSING AGREEMENT (DPDP ACT, 2023 COMPLIANCE)

**Effective Date:** `[DD Month YYYY]`  
This Data Processing Agreement (**"DPA"**) forms part of the SaaS Subscription & Service Agreement between **Nexaquare** (**"Data Processor"**) and **`[Full Registered Name of Housing Society / RWA]`** (**"Data Fiduciary"**) in compliance with **India's Digital Personal Data Protection Act, 2023 ("DPDP Act")** and rules framed thereunder.

---

## 1. Roles of the Parties
- **Society as Data Fiduciary:** Under Section 2(i) of the DPDP Act, the Society determines the purpose and means of processing Personal Data of its residents, tenants, visitors, domestic staff, and security guards.
- **Nexaquare as Data Processor:** Under Section 2(k) of the DPDP Act, Nexaquare processes Personal Data **strictly on behalf of and on the documented instructions of** the Society to deliver the SecureGate platform.

## 2. Categories of Data Principals & Personal Data Processed

| Data Principal | Personal Data Categories | Purpose of Processing |
| :--- | :--- | :--- |
| **Residents (Owners & Tenants)** | Name, email, phone number, flat/unit number, family member names, vehicle plate numbers, FCM push tokens | Portal login, visitor approval calls, maintenance billing & receipts, notices, emergency SOS. |
| **Tenants (KYC)** | Lease/Rent Agreement, PAN Card, Aadhaar Card (masked/uploaded scan), lease expiry date | Society Committee verification & police/tenancy compliance prior to granting portal access. |
| **Visitors & Delivery Agents** | Name, phone number, visit purpose/tag, entry/exit timestamps, optional visitor photo (max 10 MB) | Gate entry security, resident approval, and exit tracking. |
| **Security Guards & Daily Staff** | Name, phone number, email (for guards), shift/gate assignment, attendance logs | Gatekeeper terminal authentication, shift handover, and staff attendance. |

## 3. Obligations of the Society (Data Fiduciary)
The Society represents and warrants that:
1. **Notice & Consent (Sections 5 & 6, DPDP Act):** It has provided a clear, itemized Privacy Notice (see [**Resident & Visitor DPDP Privacy Notice**](./RESIDENT_VISITOR_DPDP_PRIVACY_NOTICE.md)) and obtained valid, free, specific, informed, and unconditional consent from Residents, Tenants, Staff, and Visitors before collecting/uploading their Personal Data into SecureGate.
2. **Lawful Purpose:** Personal Data is collected strictly for legitimate society management, gate security, and statutory compliance.
3. **Accuracy & Minimization:** Only necessary KYC and contact details are requested and kept updated.

## 4. Obligations of Nexaquare (Data Processor)
Nexaquare agrees to:
1. **Process Only on Instructions:** Process Personal Data solely to provide SecureGate services and never sell, rent, or use Resident/Tenant KYC or Visitor Photos for third-party marketing. *(Note: On the Free Community plan, non-KYC contextual/Google AdSense ads may be shown as disclosed in the Privacy Policy at `https://society.nexaquare.com/privacy`.)*
2. **Reasonable Security Safeguards (Section 8(5), DPDP Act):**
   - Multi-tenant database isolation (`society_id` scoping on all queries and APIs).
   - Private file storage for Visitor Photos and Tenant KYC/Office Documents with **`.htaccess` direct-HTTP denial** and **short-lived HMAC-signed streaming tokens**.
   - Role-Based Access Control (RBAC), CSRF token verification, bcrypt/Argon2 password hashing, and TLS/HTTPS encryption in transit.
3. **Confidentiality:** Ensure all Nexaquare personnel with system access are bound by strict confidentiality obligations.
4. **Sub-Processors:** Use only vetted infrastructure sub-processors (cloud/web hosting, SMTP email providers, Firebase Cloud Messaging for push notifications, and Razorpay where enabled by the Society) under equivalent data-protection obligations.
5. **Data Principal Rights Assistance:** Provide tools and support so the Society can fulfill resident requests for access, correction/updating (`/resident/profile`), or erasure of Personal Data under Sections 11–12 of the DPDP Act.

## 5. Personal Data Breach Notification (Section 8(6), DPDP Act)
In the event of a confirmed Personal Data breach affecting the Society's workspace:
- Nexaquare shall notify the Society's designated Super Admin / Secretary **without undue delay (and within 24–48 hours of confirmation)** with available details of the nature of the breach, affected data categories, and remediation steps.
- The Society (as Data Fiduciary) shall be responsible for statutory reporting to the **Data Protection Board of India** and affected Data Principals, with full technical cooperation from Nexaquare.

## 6. Data Retention & Deletion (Section 8(7), DPDP Act)
- **Active Term:** Personal Data is retained while the Society workspace is active or as required by Society bylaws/Indian law (e.g., financial/tax records).
- **Guest Pass Expiry:** Single-use visitor QR/PIN passes expire automatically upon gate entry or after 48 hours.
- **Post-Termination:** Upon written termination request, Nexaquare shall allow **30 days** for data export and thereafter permanently delete or anonymize all Society Personal Data from active systems (and purge backups on their standard rotation cycle), unless retention is required by Indian law.

## 7. Grievance Redressal & Contact
- **Society Data Protection / Grievance Contact:** `[Secretary / Authorized Admin Name, Email, Phone]`
- **Nexaquare Grievance Officer:** `[Name]`, Email: `developer@nexaquare.com` (or `[privacy@nexaquare.com]`), Address: `[Nexaquare Address]`

---

**Accepted & Agreed:**

| For **Nexaquare (Data Processor)** | For **`[Society Name]` (Data Fiduciary)** |
| :--- | :--- |
| Signature: ___________________ | Signature & Seal: ___________________ |
| Name & Title: `[Name, Title]` | Name & Title: `[Name, Chairman/Secretary]` |
| Date: `________________` | Date: `________________` |
