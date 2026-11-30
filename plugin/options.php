<?php

return  [
    'servicesConfig' => [
        'mastodon' => [
            'class' => mauricerenck\IndieConnector\Mastodon::class,
            'name' => 'mastodon',
            'label' => 'Mastodon',
            'icon' => 'mastodon',
            'maxTextLength' => 500
        ],
    ]
];
