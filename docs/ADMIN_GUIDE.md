# DeepVault Witness — Nextcloud Administrator Guide

## 1. Architecture & Data Privacy
- **Zero-Content Witnessing:** Document bytes never leave your Nextcloud server. Nextcloud computes the FIPS 180-4 **SHA-256** hash locally and sends only the hash, filename, byte size, attestation reason, deterministic subject UUID, and actor attribution (`X-Actor-ID`, `X-Actor-Role`, `X-MFA-Confirmed`) over HTTPS to `https://api.getdeepvault.com`.
- **Requirements:** Nextcloud 25–35, outbound HTTPS (`443`) from Nextcloud to `https://api.getdeepvault.com`, and optionally **LibreSign** for automatic signature witnessing.
- **Dossier Proxy & CSP:** Verification Dossiers are proxied through Nextcloud (`ContentSecurityPolicy` enforced) so your DeepVault API key is never exposed in browser URLs.

## 2. Installation & Activation
1. Install and enable **DeepVault Witness** (`deepvault`) from the Nextcloud App Store (or run `occ app:enable deepvault`).
2. Open **Administration settings → Security → DeepVault**.
3. Click **Activate 14-Day Free Trial** (no credit card required; up to 500 seals; locked to your Nextcloud `instance_id`), or paste an existing DeepVault API key and click **Save**.

## 3. Configuration Reference
All settings live under **Administration settings → Security → DeepVault** (and can be inspected via `occ config:list deepvault`):

| Setting | Key | Default | Description |
| --- | --- | --- | --- |
| **API Endpoint** | `api_endpoint` | `https://api.getdeepvault.com` | DeepVault ledger URL. |
| **API Key** | `api_key` | *(provisioned on trial)* | Tenant API key (`dv_test_...` / `dv_live_...`). |
| **UI Visibility** | `ui_visibility` | `all` | Controls who sees manual sealing UI: `all`, `admins`, or `groups`. |
| **Allowed Groups** | `allowed_groups` | *(empty)* | Comma-separated Nextcloud group IDs when `ui_visibility = groups`. |
| **LibreSign Auto-Sealing** | `libresign_mode` | `final` | `final` (seal when all signers finish), `all` (seal every signature event), or `off` (manual only). Background LibreSign sealing stays active regardless of `ui_visibility`. |

## 4. User Workflow & Drift Detection
- **Manual Seal:** In **Files**, click `...` on any file → **Seal with DeepVault** (or **Re-seal with DeepVault**), enter an attestation reason (e.g., `Approved`, `Reviewed`), and confirm.
- **Shield Badges:**
  - **Green Shield:** Live file SHA-256 matches the latest external seal. Click to open the **Verification Dossier**.
  - **Red Shield (Drift Detected):** File bytes changed since the last seal. Click to inspect the chronological hash-transition history in the Dossier or re-seal the updated revision.

## 5. Audit Exports & Compliance Dossiers
- **Verification Dossier:** Printable HTML/PDF chain-of-custody report showing every seal, actor, UTC timestamp, and drift transition.
- **CSV Exports:** In **Administration settings → Security → DeepVault**, download:
  - **Asset Manifest CSV** (all witnessed subjects and latest hashes)
  - **Cryptographic Ledger Audit CSV** (full forward-linked audit chain)

## 6. Quotas, Notifications & Read-Only Lapsed Policy
- **Notifications:** Admins receive in-app Nextcloud notifications at **90% seal quota** and **Day 10 of the 14-day trial** (`<= 4` days remaining).
- **Read-Only Lapsed Guarantee:** If a trial expires or a plan limit is reached, new seal requests return `402 Payment Required`, while **all existing Verification Dossiers and CSV audit exports remain permanently accessible**.
- **Pro Upgrade:** Upgrade self-serve (`$99/mo`, 500 seals/month reset monthly) from **Administration settings → Security → DeepVault**, or visit [https://getdeepvault.com](https://getdeepvault.com) for Enterprise / Bring-Your-Own-S3 (BYOS).

## 7. Quick Troubleshooting (`occ`)

    # Inspect current DeepVault settings
    php occ config:list deepvault

    # Test outbound TLS from the Nextcloud host/container
    curl -sSf https://api.getdeepvault.com/health

Support: `support@getdeepvault.com`
