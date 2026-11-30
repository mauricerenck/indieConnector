<?php

namespace mauricerenck\IndieConnector;

use Exception;

return [
    'icShare/(:any)' => [
        'load' => function (string $id) {
            $page = page('page://' . $id);

            if (!$page) {
                return true;
            }

            $panelHandler = new PanelHandler();
            $fields = $panelHandler->getServicesDialogFields($page);
            $textValues = $panelHandler->getPostFieldValues($page);
            $serviceItems = $panelHandler->getServiceItems($page);
            $isDraft = $page->isDraft();

            $fieldValues = [
                'skipUrl' => $page->icSkipUrl()->toBool(),
                'services' => $serviceItems,
                // 'services' => array_column(
                //     array_filter($serviceItems, fn($i) => $i['selectable'] ?? true),
                //     'value'
                // ),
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
        'submit' => function (string $id) {
            $page = page('page://' . $id);

            if (!$page) {
                return true;
            }

            $postHandler = new PostHandler();

            $services = get('services');
            $textFields = [];
            foreach ($services as $service) {
                $key = $service['value'] . 'Text';
                $textFields[$key] = get($key);
                $text = get($key);
                $postHandler->sendOrSchedulePost($page, $service['value'], $text);
            }



            FlowDebug::step('submit', $id, 'submit', 'info', '', [$textFields, $services]);
            return true;

            $overwriteField = option('mauricerenck.indieConnector.post.textfields', ['description']);
            $overwriteField = (is_array($overwriteField)) ? $overwriteField[0] : $overwriteField;

            $page = page('page://' . $id);

            if (!$page) {
                return true;
            }

            $isDraft = $page->isDraft();

            if (!is_array($services) && !$isDraft) {
                return true;
            }

            try {
                if ($page->isSkipUrl()->toBool() !== $skipUrl) {
                    $page = $page->update(['icSkipUrl' => $skipUrl]);
                }

                if (!$isDraft) {
                    $postResults = [];
                    $sender = new Sender();

                    if (in_array('mastodon', $services)) {
                        $mastodonSender = new Mastodon();
                        $mastodonPost = $mastodonSender->sendPost($page, $text);

                        if ($mastodonPost !== false) {
                            $postResults[] = $mastodonPost;
                        }
                    }

                    if (in_array('bluesky', $services)) {
                        $bluesky = new Bluesky();
                        $blueskyPost = $bluesky->sendPost(page: $page, manualTextMessage: $text);

                        if ($blueskyPost !== false) {
                            $postResults[] = $blueskyPost;
                        }
                    }

                    $sender->updateExternalPosts($postResults, $page);
                    $sender->updateResponseCollectionUrls($postResults, $page);
                }

                if ($savePostText == true) {
                    $page = $page->update([$overwriteField => $text]);
                }

                return true;
            } catch (\Exception $e) {
                return throw new Exception('Failed to send post to Mastodon: ' . $e->getMessage());
            }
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
        'submit' => function (string $id) {
            $page = page('page://' . $id);

            if (!$page) {
                return true;
            }

            try {
                $webmentions = new WebmentionSender();
                $webmentions->sendWebmentions($page);

                return true;
            } catch (\Exception $e) {
                return throw new Exception('Failed to send post to Mastodon: ' . $e->getMessage());
            }
        },
    ],
];
