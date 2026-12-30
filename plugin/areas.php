<?php

namespace mauricerenck\IndieConnector;

$panelButtons = include_once __DIR__ . '/areas-buttons.php';
$panelDialogs = include_once __DIR__ . '/areas-dialogs.php';

$panelViews = [];
if (PluginOptions::get('panel.view.enabled', true) === true) {
    $panelViews = include_once __DIR__ . '/areas-views.php';
}

return [
    'indieConnector' => $panelViews,
    'site' => [
        'buttons' => $panelButtons,
        'dialogs' => $panelDialogs,
    ],
];
