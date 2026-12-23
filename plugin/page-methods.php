<?php

namespace mauricerenck\IndieConnector;

return [
    'icGetMastodonUrl' => function () {
        // FIXME
        $sender = new ExternalPostSender();
        $data = $sender->getPostTargetUrlAndStatus('mastodon', $this);
        return $data['url'];
    },
    'icGetBlueskyUrl' => function () {
        // FIXME
        $bluesky = new Bluesky();
        $urls = $bluesky->getUrlsFromPage($this);
        return $urls['http'];
    },
    'icGetResponses' => function () {
        $frontendHandler = new FrontendHandler();
        return $frontendHandler->getResponsesForPage($this->uuid()->id());
    }
];
