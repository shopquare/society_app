# Round 3 QA Test Data Guide

Round 3 preserved the existing local multi-society `securegate_v2` hierarchy (`10`, `25`, `42`) and added non-destructive verification transactions cleanly.

| Society | `society_id` | Invite Code | Buildings / Blocks | Floors Sum | R2 Configured Flats | Total Units (`sms_units`) | Active Test Roles Used in Round 3 |
|---|---:|---|---|---:|---:|---:|---|
| **Sunshine Residency** | `10` | `SUN010` | Tower A (`1101`), Tower B (`1102`), Tower C (`1103`) | `15` | `60` | `65` | `admin@soca.test`, `chairman@soca.test`, `treasurer@soca.test`, `secmgr@soca.test`, `facmgr@soca.test`, `guard1/2@soca.test`, `r2_ta_owner1@soca.test`, `r2_ta_co1@soca.test`, `r2_ta_fl3@soca.test`, `r2_tb_owner1@soca.test`, `r2_tc_owner1@soca.test`, `r2_noflat@soca.test` |
| **Green Valley Apartments** | `25` | `GRN025` | Tower A (`2501`), Tower B (`2502`) | `16` | `80` | `85` | `admin@socb.test`, `guard1@socb.test`, `r2_gva_101@socb.test` |
| **Royal Heights** | `42` | `ROY042` | Block A (`4201`), Block B (`4202`), Block C (`4203`), Block D (`4204`) | `16` | `96` | `101` | `admin@socc.test` |
| **R3QA Society (Onboarding Test)** | `44` | `R383024` | `Tower A` | `10` | `0` | — | Created live during `BUG-005` retest via `POST /api/register_society.php` |
| **Platform Super Admin** | `10` | — | — | — | — | — | `platform@securegate.test` (`is_platform_admin = 1`) |

- **Post-Audit Cleanup Note:** Test artifacts generated in Round 3 (e.g., temporary society `44`, invalid ad file under `uploads/ads/`, ₹50,000 overpaid receipt test row under `r2_ta_owner1@soca.test`, cross-society `sms_vendor_payments`/`sms_discussion_restrictions` proof rows) remain inspectable in `securegate_v2` and should be truncated/cleaned prior to importing clean staging data. Zero application code files were modified during Round 3.
