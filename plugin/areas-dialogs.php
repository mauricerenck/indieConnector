<?php

namespace mauricerenck\IndieConnector;

use Kirby\Toolkit\Str;

use Exception;

return [
    'icShare/(:any)' => [
        'load' => function (string $pageUuid) {
            $page = page('page://' . $pageUuid);

            if (!$page) {
                return true;
            }

            $isDraft = $page->isDraft();

            $panelHandler = new PanelHandler();
            $fields = $panelHandler->getServicesDialogFields($page);
            $textValues = $panelHandler->getPostFieldValues($page);
            $serviceItems = $panelHandler->getServiceItems($page);
            $servicesValues = array_column($serviceItems, 'id');

            $fieldValues = [
                'skipUrl' => $page->icSkipUrl()->toBool(),
                'services' => array_map(fn($i) => $i, $servicesValues),
                ...$textValues,
            ];

            return [
                'component' => 'k-form-dialog',
                'props' => [
                    'size' => 'large',
                    'fields' => $fields,
                    'value' => $fieldValues,
                    'submitButton' => [
                        'icon' => $isDraft ? 'clock' : 'share',
                        'text' => $isDraft ? 'Post on publish' : 'Post now',
                        'theme' => $isDraft ? 'green-icon' : 'green'
                    ],
                ],
            ];
        },
        'submit' => function (string $pageUuid) {
            $page = page('page://' . $pageUuid);

            if (!$page) {
                return true;
            }

            $services = get('services');
            if (is_null($services)) {
                return false;
            }

            $postHandler = new PostHandler();
            $defaultText = get('defaultText', '');
            $postTexts = [];
            foreach ($services as $service) {
                $key = $service . 'Text';
                $postTexts[$service] = get($key);

                if (!is_null($postTexts[$service])) {
                    $defaultText = $postTexts[$service];
                }
            }

            foreach ($postTexts as $service => $text) {
                $postText = (is_null($text) || empty($text)) ? $defaultText : $text;
                $postHandler->sendOrSchedulePost($page, $service, $postText);
            }

            return true;
        },
    ],
    'icSendWebmentions/(:any)' => [
        'load' => function () {
            return [
                'component' => 'k-text-dialog',
                'props' => [
                    'size' => 'small',
                    'text' => 'Sends Webmentions to all URLs found on this page.',
                    'submitButton' => [
                        'icon' => 'live',
                        'text' => 'Send',
                        'theme' => 'green'
                    ],
                ],
            ];
        },
        'submit' => function (string $pageUuid) {
            $page = page('page://' . $pageUuid);

            if (!$page) {
                return true;
            }

            try {
                $webmentions = new WebmentionSender();
                $webmentions->sendWebmentions($page);

                return true;
            } catch (\Exception $e) {
                return throw new Exception('Failed to send webmentions: ' . $e->getMessage());
            }
        },
    ],
    'icReplyToPost/(:any)/(:any)' => [
        'load' => function (string $service, string $replyToId) {
            $serviceConfigs = PluginOptions::get('servicesConfig');
            $textMaxLength = $serviceConfigs[$service]['maxTextLength'];

            $responseCollector = new ResponseCollector();
            $posts = $responseCollector->getResponsesByExternalId($replyToId);

            if (is_null($posts)) {
                return false;
            }

            $post = $posts->first();
            $postContent = Str::unhtml($post->response_content);

            return [
                'component' => 'k-form-dialog',
                'props' => [
                    'size' => 'medium',
                    'fields' => [
                        'replyText' => [
                            'label' => "{$post->source_name} (@{$post->source_handle})",
                            'type' => 'info',
                            'theme' => 'text',
                            'text' => $postContent
                        ],
                        'postText' => [
                            'label' => "Your reply on {$service}",
                            'type' => 'textarea',
                            'buttons' => false,
                            'size' => 'small',
                            'maxlength' => $textMaxLength,
                            'required' => true,
                        ],
                    ],
                    'submitButton' => [
                        'icon' =>  'share',
                        'text' => 'Send',
                        'theme' =>  'green'
                    ],
                ],
            ];
        },
        'submit' => function ($service, $replyToId) {
            $postText = get('postText', null);

            if (is_null($postText)) {
                return false;
            }

            $postHandler = new PostHandler();
            $postHandler->replyToPost($replyToId, $postText, $service);


            return true;
        },
    ],
    'icMuteResponse/(:any)' => [
        'load' => function (string $responseId) {
            return [
                'component' => 'k-text-dialog',
                'props' => [
                    'size' => 'medium',
                    'text' => "Do you really want to mute this response? It will no longer be visible.",
                    'theme' => 'negative'
                ],
            ];
        },
        'submit' => function (string $responseId) {
            $responseCollector = new ResponseCollector();
            return $responseCollector->muteResponse($responseId);
        },
    ],
    'icBlockProfile' => [
        'load' => function () {
            $profileUrl = kirby()->request()->query()->get('profileUrl');
            return [
                'component' => 'k-form-dialog',
                'props' => [
                    'size' => 'small',
                    'text' => "Do you really want to block this user? You will no longer receive responses, and all the users' responses will be muted.",
                    'theme' => 'negative',
                    'fields' => [
                        'profileUrl' => [
                            'type' => 'hidden',
                        ],
                    ],
                    'value' => [
                        'profileUrl' => $profileUrl,
                    ],
                ],

            ];
        },
        'submit' => function () {
            $profileUrl = get('profileUrl');
            $responseCollector = new ResponseCollector();
            return $responseCollector->blockProfile($profileUrl);
        },
    ],
    'icUnblockProfile' => [
        'load' => function () {
            $profileUrl = kirby()->request()->query()->get('profileUrl');
            return [
                'component' => 'k-form-dialog',
                'props' => [
                    'size' => 'small',
                    'text' => "Do you really want to unblock this user? New responses will be fetched, and all the users' responses will be unmuted.",
                    'theme' => 'negative',
                    'fields' => [
                        'profileUrl' => [
                            'type' => 'hidden',
                        ],
                    ],
                    'value' => [
                        'profileUrl' => $profileUrl,
                    ],
                ],

            ];
        },
        'submit' => function () {
            $profileUrl = get('profileUrl');
            $responseCollector = new ResponseCollector();
            return $responseCollector->unblockProfile($profileUrl);
        },
    ],

    'icFetchResponses' => [
        'load' => function () {
            return [
                'component' => 'k-text-dialog',
                'props' => [
                    'size' => 'small',
                    'text' => "New responses will be fetched, this can take some time, please be patient.",
                ],

            ];
        },
        'submit' => function () {
            $responseCollector = new ResponseCollector();
            $responseCollector->collectNewResponses();
            return true;
        },
    ],
    'icProcessWebmentions' => [
        'load' => function () {
            return [
                'component' => 'k-text-dialog',
                'props' => [
                    'size' => 'small',
                    'text' => "Queued webmentions – incoming and outgoing – will be processed. This can take some time, please be patient.",
                ],

            ];
        },
        'submit' => function () {
            $webmentionHandler = new WebmentionHandler();
            $webmentionHandler->processIncomingWebmentionQueue();
            $webmentionHandler->processOutgoingWebmentionQueue();

            return true;
        },
    ],
];
