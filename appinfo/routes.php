<?php
return [
    'routes' => [
        ['name' => 'witness#witness', 'url' => '/api/witness', 'verb' => 'POST'],
        ['name' => 'witness#status', 'url' => '/api/status', 'verb' => 'POST'],
        ['name' => 'witness#dossier', 'url' => '/api/dossier/{fileId}', 'verb' => 'GET'],
        ['name' => 'settings#index', 'url' => '/settings', 'verb' => 'GET'],
        ['name' => 'settings#save', 'url' => '/settings', 'verb' => 'POST'],
        ['name' => 'settings#activateSandbox', 'url' => '/settings/activate-sandbox', 'verb' => 'POST'],
        ['name' => 'settings#startCheckout', 'url' => '/settings/checkout', 'verb' => 'POST'],
        ['name' => 'settings#downloadManifest', 'url' => '/settings/export/manifest', 'verb' => 'GET'],
        ['name' => 'settings#downloadAudit', 'url' => '/settings/export/audit', 'verb' => 'GET'],
    ]
];
