<?php

namespace mauricerenck\IndieConnector;

use Kirby\Http\Response;
use Kirby\Cms\Page;

return [
    [
        'pattern' => '(:all)',
        'method' => 'GET|POST|PUT',
        'action' => function ($slug) {
            // FIXME: handle deleted pages
            // $webmentions = new WebmentionSender();
            // if ($webmentions->returnAsDeletedPage($slug)) {
            //     return new Response('Gone', 'text/plain', 410);
            // }

            $this->next();
        },
    ],
    [
        'pattern' => '(indieConnector|indieconnector)/webmention',
        'method' => 'POST',
        'action' => function () {
            $request = kirby()->request();
            $data = $request->data();

            if (!isset($data) || empty($data)) {
                return new Response('No POST data found', 'text/plain', 400); // Not Acceptable
            }

            $webmentionHandler = new WebmentionHandler();
            return $webmentionHandler->receiveWebmention($data);

            //             $webmentionReceiver = new WebmentionReceiver();
            //             $result = $webmentionReceiver->processIncomingWebmention($data);
            //
            //             if ($result instanceof Response) {
            //                 return $result;
            //             }
            //
            //             kirby()->trigger('indieConnector.webmention.queue', [
            //                 'targetUrl' => $result['urls']['target'],
            //                 'sourceUrl' => $result['urls']['source'],
            //             ]);
            //
            //             return new Response('Webmention received', 'text/plain', 202); // Accepted
        },
    ],
    [
        'pattern' => '(indieConnector|indieconnector)/process-queue/webmentions',
        'method' => 'POST',
        'action' => function () {
            $request = kirby()->request();
            $data = $request->data();

            if (!isset($data) || empty($data)) {
                return new Response('No POST data found', 'text/plain', 400); // Not Acceptable
            }

            $utils = new Utils();
            if (!$utils->hasValidSecret($data)) {
                return new Response('Authentication failed', 'text/plain', 401);
            }

            kirby()->trigger('indieConnector.webmention.processQueue', [
                'limit' => $data['limit'] ?? 10,
            ]);

            return new Response('Queue processed', 'text/plain', 202); // Accepted
        },
    ],
    [
        'pattern' => '(indieConnector|indieconnector)/webhook/webmentionio',
        'method' => 'POST',
        'action' => function () {
            $request = kirby()->request();
            $data = $request->data();

            if (!isset($data) || empty($data)) {
                return new Response('No POST data found', 'text/plain', 400); // Not Acceptable
            }

            $webmentionIo = new WebmentionIo();

            if (!$webmentionIo->hasValidSecret($data)) {
                return new Response('Authentication failed', 'text/plain', 401);
            }

            $result = $webmentionIo->processIncomingWebmention($data);

            if ($result instanceof Response) {
                return $result;
            }

            $webmention = [
                'type' => $webmentionIo->getWebmentionType($data),
                'targetUrl' => $result['urls']['target'],
                'sourceUrl' => $result['urls']['source'],
                'title' => '',
                'author' => $webmentionIo->getAuthor($data),
                'content' => $webmentionIo->getContent($data),
                'published' => $webmentionIo->getPubDate($data),
            ];

            $hookData = $webmentionIo->convertToHookData($webmention, $result['urls']);

            kirby()->trigger('indieConnector.webmention.received', [
                'webmention' => $hookData,
                'targetPage' => $result['urls']['target'],
            ]);

            return new Response('Webmention received', 'text/plain', 202); // Accepted
        },
    ],
    [
        'pattern' => '^.well-known/((host-meta|webfinger).(:any)|(host-meta|webfinger))',
        'method' => 'OPTIONS|GET|POST|PUT',
        'action' => function ($file) {
            if (!option('mauricerenck.indieConnector.activityPubBridge', false)) {
                return false;
            }

            $query = kirby()->request()->query()->toArray();

            $queryString = [];
            foreach ($query as $key => $value) {
                $queryString[] = $key . '=' . $value;
            }

            $redirectUrl = 'https://fed.brid.gy/.well-known/' . $file . '?' . implode('&', $queryString);

            die(header('Location: ' . $redirectUrl));
        },
    ],
    [
        'pattern' => '(indieConnector|indieconnector)/response/(:any)',
        'method' => 'GET',
        'action' => function ($_ic, $responseId) {
            $request = kirby()->request();
            $data = $request->data();

            $collector = new ResponseCollector();
            $response = $collector->getSingleResponse($responseId);

            if ($response->queueStatus === 'redirecting') {
                return go($response->response_url);
            }

            $targetPage = page('page://' . $response->page_uuid);

            return new Page([
                'slug' => 'indie-post-response/' . $responseId,
                'template' => 'indie-post-response',
                'content' => [
                    'title' => $response->response_type,
                    'text'  => $response->response_text,
                    'responseType' => $response->response_type,
                    'targetPage' => $targetPage->url(),
                    'responseUrl' => $response->response_url,
                    'responseDate' => $response->response_date,
                    'responseSource' => 'ic-src-' . $response->response_source,
                    'responseId' => $responseId,
                    'authorName' => $response->author_name(),
                    'authorUrl' => $response->author_url,
                    'authorAvatar' => $response->author_avatar(),
                    'panelPreview' => isset($data['panelPreview']),
                ]
            ]);
        },
    ],
    [
        'pattern' => '(indieConnector|indieconnector)/cron/queue-responses',
        'method' => 'GET',
        'action' => function () {
            // get secret from query string
            $request = kirby()->request();
            $data = $request->data();

            $utils = new Utils();
            if (!$utils->hasValidSecret($data)) {
                return new Response('Authentication failed', 'text/plain', 401);
            }

            $collector = new ResponseCollector();

            if (!$collector->isEnabled()) {
                return new Response('Feature is disabled', 'text/plain', 403);
            }

            $collector->collectNewResponses();

            return new Response('OK', 204);
        },
    ],
    [
        'pattern' => '(indieConnector|indieconnector)/cron/fetch-responses',
        'method' => 'GET',
        'action' => function () {
            // get secret from query string
            $request = kirby()->request();
            $data = $request->data();

            $receiver = new Receiver();
            if (!$receiver->hasValidSecret($data)) {
                return new Response('Authentication failed', 'text/plain', 401);
            }

            $collector = new ResponseCollector();

            if (!$collector->isEnabled()) {
                return new Response('Feature is disabled', 'text/plain', 403);
            }

            $responses = $collector->processResponses();

            if (is_null($responses)) {
                return new Response('OK', 204);
            }

            if (count($responses) === 0) {
                return new Response('OK', 204);
            }

            $webmentionReceiver = new WebmentionReceiver();

            $processedIds = [];
            foreach ($responses as $response) {
                $webmentionReceiver->triggerWebmentionHook($response, $response['page_uuid']);
                $processedIds[] = $response['id'];
            }

            $collector->markProcessed($processedIds);

            return new Response('OK', 204);
        },
    ],
    [
        'pattern' => '(indieConnector|indieconnector)/mastodon/test',
        'method' => 'GET',
        'action' => function () {
            $mastodon = new Mastodon();
            $mastodon->fetchResponseByType('https://mastodon.online/@mauricerenck/117723286246688200', [], 'mention-of');
            $mastodon->fetchResponseByType('https://mastodon.online/@mauricerenck/117723286246688200', [], 'in-reply-to');
            $mastodon->fetchResponseByType('https://mastodon.online/@mauricerenck/117723286246688200', [], 'like-of');
            $mastodon->fetchResponseByType('https://mastodon.online/@mauricerenck/117723286246688200', [], 'repost-of');
            return new Response('OK', 204);
        },
    ],
];
