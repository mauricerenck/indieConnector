<?php

namespace mauricerenck\IndieConnector;

return [
    'icGetMastodonUrl' => function () {
        $frontendHandler = new FrontendHandler();
        $urls = $frontendHandler->getPostUrls($this->uuid()->id());

        if ($urls->count() === 0) {
            return null;
        }

        $service = $urls->findBy('service', 'mastodon');
        return $service ? $service->url() : null;
    },
    'icGetBlueskyUrl' => function () {
        $frontendHandler = new FrontendHandler();
        $urls = $frontendHandler->getPostUrls($this->uuid()->id());

        if ($urls->count() === 0) {
            return null;
        }

        $service = $urls->findBy('service', 'bluesky');
        return $service ? $service->url() : null;
    },
    'icGetResponses' => function () {
        $frontendHandler = new FrontendHandler();
        return $frontendHandler->getResponsesForPage($this->uuid()->id());
    }
];
