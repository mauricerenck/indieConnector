<?php

return  [
    'sqlitePath' => kirby()->root('site') . '/.sqlite/',
    'servicesConfig' => [
        'mastodon' => [
            'class' => mauricerenck\IndieConnector\Mastodon::class,
            'name' => 'mastodon',
            'label' => 'Mastodon',
            'icon' => 'mastodon',
            'maxTextLength' => 500
        ],
        'bluesky' => [
            'class' => mauricerenck\IndieConnector\Mastodon::class,
            'name' => 'bluesky',
            'label' => 'Bluesky',
            'icon' => 'bluesky',
            'maxTextLength' => 300
        ],
    ]
];
