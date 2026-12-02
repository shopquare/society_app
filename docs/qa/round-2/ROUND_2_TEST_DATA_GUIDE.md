# Round 2 QA Test Data Guide

Dataset built cleanly in `securegate_v2` (`localhost`) preserving existing records while establishing the 3-society, 9-building, 236-flat multi-level hierarchy.

---

## 1. Society → Building → Floor → Flat Counts

| Society | `society_id` | Code | Buildings Created | Floors / Bldg | Flats / Floor | Flats Created (R2) | Total Units in DB (incl. R1) |
|---|---:|---|---|---:|---:|---:|---:|
| **Sunshine Residency** | `10` | `SUN010` | `Tower A` (`1101`, `TA`), `Tower B` (`1102`, `TB`), `Tower C` (`1103`, `TC`) | `5` (`15` tower-floors) | `4` | **`60`** (`TA-101..504`, `TB-101..504`, `TC-101..504`) | `65` |
| **Green Valley Apartments** | `25` | `GRN025` | `Tower A` (`2501`, `GVA`), `Tower B` (`2502`, `GVB`) | `8` (`16` tower-floors) | `5` | **`80`** (`GVA-101..805`, `GVB-101..805`) | `85` |
| **Royal Heights** | `42` | `ROY042` | `Block A` (`4201`, `RHA`), `Block B` (`4202`, `RHB`), `Block C` (`4203`, `RHC`), `Block D` (`4204`, `RHD`) | `4` (`16` block-floors) | `6` | **`96`** (`RHA-101..406`..`RHD-101..406`) | `101` |
| **Totals** | **3** | — | **9 Buildings / Blocks** | **47** *(3×5 + 2×8 + 4×4)* | — | **236 Flats** | **251** |

*(Note: Individual floor depth sums to `15 + 16 + 16 = 47` building-floors across the 9 structures, creating `60 + 80 + 96 = 236` flats; `5 + 8 + 4 = 17` distinct floor numbering levels.)*

---

## 2. Multi-Level User Distribution (55 Total Users Across Societies 10, 25, 42)

- **Round 1 Core Accounts Preserved:** Platform Super Admin (`platform@securegate.test`), 3 Society Admins (`admin@soca/b/c.test`), 15 Committee Sub-Role Users (`chairman/secretary/treasurer/secmgr/facmgr@soca/b/c.test`), 6 Guards (`guard1/2@soca/b/c.test`), and 15 Residents (`res1..5@soca/b/c.test`).
- **Round 2 Multi-Building / Co-Resident / Tenant / Unassigned Accounts Added (`r2_*.test`, synthetic password `QaTest@2026`):**
  - **Society A (`10`):**
    - `r2_ta_owner1@soca.test` (`id=5101`, Owner, Tower A `TA-101`, with 2 family members)
    - `r2_ta_co1@soca.test` (`id=5102`, Tenant co-resident in **same flat `TA-101`**)
    - `r2_ta_fl3@soca.test` (`id=5103`, Owner, Tower A Floor 3 `TA-302`)
    - `r2_tb_owner1@soca.test` (`id=5104`, Owner, Tower B Floor 2 `TB-201`, with family member)
    - `r2_tb_tenant@soca.test` (`id=5105`, Tenant, Tower B Floor 4 `TB-404`)
    - `r2_tc_owner1@soca.test` (`id=5106`, Owner, Tower C Floor 5 `TC-501`)
    - `r2_noflat@soca.test` (`id=5107`, Resident with **no flat assignment**)
  - **Society B (`25`):** `r2_gva_101@socb.test` (Owner `GVA-101`), `r2_gvb_605@socb.test` (Tenant `GVB-605`), `r2_noflat@socb.test` (Unassigned)
  - **Society C (`42`):** `r2_rha_101@socc.test` (`RHA-101`), `r2_rhb_204@socc.test` (`RHB-204`), `r2_rhc_305@socc.test` (Tenant `RHC-305`), `r2_rhd_406@socc.test` (`RHD-406`)
- **Volume Rows Added (Soc 10):** `120` synthetic `LoadTest Visitor` rows (`127` total) and `100` `LOAD-10-*` invoice rows (`108` total).
