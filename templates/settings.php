softi@mauticpi:~/deepvault-sandbox $ cat apps/deepvault/templates/settings.php
<div class="section" id="deepvault-settings">
    <h2>DeepVault Witness Configuration</h2>
    <form id="deepvault-form" method="post" action="<?php p($_['saveUrl']); ?>">
        <input type="hidden" name="requesttoken" value="<?php p($_['requesttoken']); ?>">
        <p>
            <label for="deepvault_api_endpoint">DeepVault API Base URL:</label><br>
            <input type="text" id="deepvault_api_endpoint" name="apiEndpoint" style="width: 350px;" value="<?php p($_['apiEndpoint']); ?>" />
        </p>
        <p>
            <label for="deepvault_api_key">DeepVault Tenant API Key (<code>dv_live_...</code> / <code>dv_test_...</code>):</label><br>
            <input type="password" id="deepvault_api_key" name="apiKey" style="width: 350px;" value="<?php p($_['apiKey']); ?>" />
            <?php if (empty($_['trialActivated']) && empty($_['apiKey'])): ?>
                <button type="button" id="deepvault-activate-trial" class="button" data-url="<?php p($_['activateSandboxUrl'] ?? ''); ?>" style="margin-left: 8px;">Activate 14-Day Free Trial</button>
            <?php endif; ?>
            <?php if (!str_starts_with((string)($_['apiKey'] ?? ''), 'dv_live_')): ?>
                <button type="button" id="deepvault-upgrade-pro" class="button primary" data-url="<?php p($_['checkoutUrl'] ?? ''); ?>" style="margin-left: 8px;">Upgrade to Pro (500 Seals)</button>
            <?php endif; ?>
            <span id="deepvault-trial-status" style="margin-left: 8px; font-weight: bold; <?php if (!empty($_['proActivated'])) p('color: green;'); ?>">
                <?php if (!empty($_['proActivated'])) p('✔ Pro Plan Activated (500 Seals)!'); ?>
            </span>
        </p>
        <p>
            <label for="deepvault_ui_visibility">Manual Seal &amp; Dossier UI Visibility (Files Explorer):</label><br>
            <select id="deepvault_ui_visibility" name="uiVisibility" style="width: 350px;">
                <option value="all" <?php if (($_['uiVisibility'] ?? 'all') === 'all') p('selected'); ?>>All Users</option>
                <option value="admins" <?php if (($_['uiVisibility'] ?? 'all') === 'admins') p('selected'); ?>>Admins Only</option>
                <option value="groups" <?php if (($_['uiVisibility'] ?? 'all') === 'groups') p('selected'); ?>>Specific Nextcloud Groups</option>
            </select><br>
            <small>Controls who sees the inline Seal &amp; Dossier controls in Files.</small>
        </p>
        <p id="deepvault-groups-row" style="<?php if (($_['uiVisibility'] ?? 'all') !== 'groups') p('display: none;'); ?>">
            <label for="deepvault_allowed_groups">Allowed Nextcloud Group IDs (comma-separated):</label><br>
            <input type="text" id="deepvault_allowed_groups" name="allowedGroups" style="width: 350px;" placeholder="admin, physicians, compliance" value="<?php p($_['allowedGroups'] ?? ''); ?>" />
        </p>
        <p>
            <label for="deepvault_libresign_mode">LibreSign Automatic Sealing:</label><br>
            <select id="deepvault_libresign_mode" name="libresignMode" style="width: 350px;">
                <option value="final" <?php if (($_['libresignMode'] ?? 'final') === 'final') p('selected'); ?>>Final Signed Document Only (Recommended — 1 seal per document)</option>
                <option value="all" <?php if (($_['libresignMode'] ?? 'final') === 'all') p('selected'); ?>>Every Signature Event (Partial + Final)</option>
                <option value="off" <?php if (($_['libresignMode'] ?? 'final') === 'off') p('selected'); ?>>Off (Manual Sealing Only)</option>
            </select>
        </p>
        <p>
            <input type="submit" class="button primary" value="Save Settings" />
            <span id="deepvault-save-status" style="margin-left: 10px; font-weight: bold;"></span>
        </p>
    </form>

    <hr style="margin: 20px 0;" />
    <h3>Usage &amp; Compliance Reports</h3>
    <p>
        <a href="<?php p($_['manifestUrl'] ?? '#'); ?>" class="button" target="_blank" rel="noopener">Download Asset Manifest CSV</a>
        <a href="<?php p($_['auditDownloadUrl'] ?? '#'); ?>" class="button" target="_blank" rel="noopener" style="margin-left: 8px;">Download Cryptographic Ledger Audit CSV</a>
    </p>
</div>
