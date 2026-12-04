<?php

namespace mauricerenck\IndieConnector;

use Kirby\Toolkit\V;
use Kirby\Cms\Url;

class UrlHandler
{
    private IndieConnectorDatabase $indieDb;

    public function __construct(
        private ?array $localHosts = null,
        private ?array $blockedSources = null,
        private ?array $blockedTargets = null,
        private ?IndieConnectorDatabase $indieDatabase = null
    ) {
        $this->localHosts =
            $localHosts ?? option('mauricerenck.indieConnector.localhosts', ['//localhost', '//127.0.0.1']);
        $this->blockedSources = $blockedSources ?? option('mauricerenck.indieConnector.blockedSources', []);
        $this->blockedTargets = $blockedTargets ?? option('mauricerenck.indieConnector.blockedTargets', []);
        $this->indieDb = $indieDatabase ?? new IndieConnectorDatabase();
    }

    /**
     * Checks if an URL fulfills all the tests to be a valid target
     *
     * @param $url the url to check
     * @return bool
     */
    public function isValidWebmentionTarget(string $url): bool
    {
        FlowDebug::step('sendWebmentions', 'isValidWebmentionTarget', 'UrlHandler:isValidWebmentionTarget', 'info');

        if (!$this->urlIsValid($url)) {
            FlowDebug::step('sendWebmentions', 'isValidWebmentionTarget', 'UrlHandler:isValidWebmentionTarget', 'info', '!urlIsValid');
            return false;
        }

        if ($this->isLocalUrl($url)) {
            FlowDebug::step('sendWebmentions', 'isValidWebmentionTarget', 'UrlHandler:isValidWebmentionTarget', 'info', 'isLocalUrl');
            return false;
        }

        if ($this->isBlockedTarget($url)) {
            FlowDebug::step('sendWebmentions', 'isValidWebmentionTarget', 'UrlHandler:isValidWebmentionTarget', 'info', 'isBlockedTarget');
            return false;
        }

        return true;
    }

    public function urlIsValid(string $url): bool
    {
        return V::url($url);
    }

    // OLD CODE
    public function urlExists(string $url): bool
    {
        $rejectedStatusCodes = [404, 403, 401, 400, 500, 501, 502, 503, 504, 505, 506, 507, 508, 510, 511];

        $curl = curl_init($url);
        curl_setopt($curl, CURLOPT_NOBODY, true);
        $result = curl_exec($curl);

        if (!$result) {
            return false;
        }

        $statusCode = curl_getinfo($curl, CURLINFO_HTTP_CODE);

        if (in_array($statusCode, $rejectedStatusCodes)) {
            return false;
        }

        return true;
    }

    public function isLocalUrl(string $url): bool
    {
        $urlHost = parse_url($url, PHP_URL_HOST);
        return in_array($urlHost, $this->localHosts);
    }

    public function skipSameHost(string $url)
    {
        $urlHost = parse_url($url, PHP_URL_HOST);
        $host = kirby()->environment()->host();

        // NOTE: backwards compatibility
        // TODO: remove in future version
        $skip =
            option('mauricerenck.indieConnector.skipSameHost', null) ??
            option('mauricerenck.indieConnector.send.skipSameHost', true);

        return $skip && $urlHost === $host;
    }

    public function isBlockedSource(string $url): bool
    {
        $host = Url::stripPath($url);

        $dbSources = $this->indieDb->select(
            table: 'webmentions_blocked_urls',
            fields: ['url', 'direction', 'created_at'],
            where: 'url LIKE "' . $host . '%" AND direction = "incoming"'
        );

        $dbSourceUrls = $dbSources !== false ? array_column($dbSources->toArray(), 'url') : [];
        $blockedSources = array_merge($this->blockedSources, $dbSourceUrls);

        $blockedSourceUrl = in_array($url, $blockedSources);
        $blockedSourceHost = in_array($host, $blockedSources);

        return $blockedSourceUrl || $blockedSourceHost;
    }

    public function isBlockedTarget(string $url): bool
    {
        $host = Url::stripPath($url);

        $dbTargets = $this->indieDb->select(
            table: 'webmentions_blocked_urls',
            fields: ['url', 'direction', 'created_at'],
            where: 'url LIKE "' . $host . '%" AND direction = "outgoing"'
        );

        $dbSourceUrls = array_column($dbTargets->toArray(), 'url');
        $blockedTargets = array_merge($this->blockedTargets, $dbSourceUrls);

        $blockedSourceUrl = in_array($url, $blockedTargets);
        $blockedSourceHost = in_array($host, $blockedTargets);

        return $blockedSourceUrl || $blockedSourceHost;
    }

    /**
     * Blocks a URL or a hostname
     *
     * @param string $url
     * @param string $direction incoming or outgoing
     * @param bool $hostOnly
     * @return bool
     */
    public function blockUrl(string $url, string $direction, bool $hostOnly): bool
    {
        $url = $hostOnly ? Url::base($url) : $url;

        $dbResult = $this->indieDb->insert(
            table: 'webmentions_blocked_urls',
            values: ['url' => $url, 'direction' => $direction],
            ignoreDuplicates: true
        );

        return $dbResult;
    }

    /**
     * Blocks a URL or a hostname
     *
     * @param string $url
     * @param string $direction incoming or outgoing
     * @param bool $hostOnly
     * @return bool
     */
    public function unblockUrl(string $url, string $direction, bool $hostOnly): bool
    {
        $url = $hostOnly ? Url::base($url) : $url;

        $dbResult = $this->indieDb->delete(
            table: 'webmentions_blocked_urls',
            where: ['url' => $url, 'direction' => $direction]
        );

        return $dbResult;
    }
}
