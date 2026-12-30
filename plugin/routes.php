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
            // we only use the source and target url from the webmention hook body
            // this way we dont need a dedicated class and can use our own process
            // this enables us to still be compatible with webmention io and strip away dependencies and overhead

            $request = kirby()->request();
            $data = $request->data();

            if (!isset($data) || empty($data)) {
                return new Response('No POST data found', 'text/plain', 400); // Not Acceptable
            }

            $utils = new Utils();
            if (!$utils->hasValidSecret($data['secret'])) {
                return new Response('Authentication failed', 'text/plain', 401);
            }

            $webmentionHandler = new WebmentionHandler();
            return $webmentionHandler->receiveWebmention($data);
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
        'pattern' => '(indieConnector|indieconnector)/cron/queue-responses',
        'method' => 'GET',
        'action' => function () {
            // FIXME: Still needed?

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
            // FIXME: Still needed?
            //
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
];
