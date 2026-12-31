<?php

return  [
    'sqlitePath' => kirby()->root('site') . '/.sqlite/',
    'servicesConfig' => [
        'mastodon' => [
            'class' => mauricerenck\IndieConnector\Mastodon::class,
            'name' => 'mastodon',
            'label' => 'Mastodon',
            'icon' => 'mastodon',
            'maxTextLength' => 500,
            'collectResponses' => true,
        ],
        'bluesky' => [
            'class' => mauricerenck\IndieConnector\AtProto::class,
            'name' => 'bluesky',
            'label' => 'Bluesky (ATProto)',
            'icon' => 'bluesky',
            'maxTextLength' => 300,
            'collectResponses' => true,
        ],
    ]
];
