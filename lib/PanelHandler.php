<?php

namespace mauricerenck\IndieConnector;

use Kirby\Toolkit\Str;
use Kirby\Cms\Page;

use Exception;

class PanelHandler
{
    private IndieConnectorDatabase $indieDb;
    protected OptionHandler $options;
    protected PostHandler $postHandler;
    protected WebmentionHandler $webmentionHandler;
    protected ResponseCollector $responseCollector;

    public function __construct(
        ?OptionHandler $options = null,
        ?PostHandler $postHandler = null,
        ?WebmentionHandler $webmentionHandler = null,
        ?ResponseCollector $responseCollector = null,
        ?IndieConnectorDatabase $indieDatabase = null,
    ) {
        $this->options = $options ?? new OptionHandler();
        $this->indieDb = $indieDatabase ?? new IndieConnectorDatabase();
        $this->postHandler = $postHandler ?? new PostHandler();
        $this->webmentionHandler = $webmentionHandler ?? new WebmentionHandler();
        $this->responseCollector = $responseCollector ?? new ResponseCollector();
    }

    /**
     * Generates props for the panel area
     *
     * @param string $year
     * @param string $month
     * @return array
     */
    public function getWebmentionProps(string $year, string $month): array
    {
        FlowDebug::step('PanelHandler', '', 'getWebmentionProps', 'info', '');
        return [
            'year' => $year,
            'month' => $month,
            'summary' => $this->getWebmentionSummary($year, $month),
            'sources' => $this->getWebmentionSources($year, $month),
            'targets' => $this->getWebmentionTargets($year, $month),
        ];
    }

    /**
     * Get a webmention summary for a year and month
     *
     * @param string $year
     * @param string $month
     * @return array
     */
    public function getWebmentionSummary(string $year, string $month): array
    {
        FlowDebug::step('PanelHandler', '', 'getWebmentionSummary', 'info', '');

        try {
            [$in, $statusBindings] = $this->indieDb->inClause('status', [
                WebmentionIncomingStatus::Published,
                WebmentionIncomingStatus::PublishedDeleted,
                WebmentionIncomingStatus::Blocked,
            ]);

            $result = $this->indieDb->select(
                table: 'webmentions_received',
                fields: ['*'],
                where: "created_at LIKE :datestring AND status IN ({$in}) ORDER BY updated_at DESC",
                bindings: ['datestring' => $year . '-' . $month . '-%'] + $statusBindings,
            );

            if ($result === false) {
                FlowDebug::step('PanelHandler', '', 'getWebmentionSummary', 'info', 'No Results');
                return [
                    'summary' => 0,
                    'likes' => 0,
                    'replies' => 0,
                    'reposts' => 0,
                    'mentions' => 0,
                    'bookmarks' => 0,
                ];
            }

            $data = [
                'summary' => $result->count() ?? 0,
                'likes' => $result->filterBy('mention_type', 'like-of')->count() ?? 0,
                'replies' => $result->filterBy('mention_type', 'in-reply-to')->count() ?? 0,
                'reposts' => $result->filterBy('mention_type', 'repost-of')->count() ?? 0,
                'mentions' => $result->filterBy('mention_type', 'mention-of')->count() ?? 0,
                'bookmarks' => $result->filterBy('mention_type', 'bookmark-of')->count() ?? 0,
            ];

            FlowDebug::step('PanelHandler', '', 'getWebmentionSummary', 'info', 'summary', $data);
            return $data;
        } catch (Exception $e) {
            FlowDebug::step('PanelHandler', '', 'getWebmentionSummary', 'error', 'summary', $e);
            return [
                'summary' => 0,
                'likes' => 0,
                'replies' => 0,
                'reposts' => 0,
                'mentions' => 0,
                'bookmarks' => 0,
            ];
        }
    }


    /**
     * Get all webmention sources for a year and month
     *
     * @param string $year
     * @param string $month
     * @return array
     */
    public function getWebmentionSources(string $year, string $month): array
    {
        FlowDebug::step('PanelHandler', '', 'getWebmentionSources', 'info', '');

        try {
            [$in, $statusBindings] = $this->indieDb->inClause('status', [
                WebmentionIncomingStatus::Published,
                WebmentionIncomingStatus::PublishedDeleted,
                WebmentionIncomingStatus::Blocked,
            ]);

            $result = $this->indieDb->select(
                table: 'webmentions_received',
                fields: ['*'],
                where: "created_at LIKE :datestring AND status IN ({$in}) ORDER BY updated_at DESC",
                bindings: ['datestring' => $year . '-' . $month . '-%'] + $statusBindings,
            );

            if (is_null($result)) {
                FlowDebug::step('PanelHandler', '', 'getWebmentionSources', 'info', 'No Results');
                return [];
            }

            $sources = [];
            foreach ($result->data as $webmention) {
                $host = parse_url($webmention->source_url, PHP_URL_HOST);
                $id = Str::camel(Str::replace($webmention->source_url, '.', ' '));

                $targetPage = page('page://' . $webmention->page_uuid);
                if (!is_null($targetPage)) {
                    $targetPanelUrl = $targetPage->panel()->url();
                    $targetTitle = $targetPage->title()->value();
                    $targetUrl = $targetPage->url();
                }

                if (!isset($sources[$id])) {
                    $sources[$id] = [
                        'host' => $host,
                        'target_url' => $targetUrl ?? '#',
                        'target_name' => $targetTitle ?? 'unknown target',
                        'target_panel_url' => $targetPanelUrl ?? '#',
                        'source_id' => $webmention->id,
                        'source_url' => $webmention->source_url,
                        'source_name' => !empty($webmention->source_name) ? $webmention->source_name : $host,
                        'source_profile_url' => !empty($webmention->source_profile_url) ? $webmention->source_profile_url : $host,
                        'source_avatar' => $webmention->source_avatar,
                        'updated_at' => $webmention->updated_at,
                        'likes' => 0,
                        'replies' => 0,
                        'reposts' => 0,
                        'mentions' => 0,
                        'bookmarks' => 0,
                        'sum' => 0,
                        'blocked' => $webmention->blocked == 1,
                    ];
                }

                $mentionType = $this->mentionTypeToJsonType($webmention->mention_type);
                $sources[$id][$mentionType]++;
            }

            FlowDebug::step('PanelHandler', '', 'getWebmentionSources', 'info', 'sources', $sources);
            return $sources;
        } catch (Exception $e) {
            return [];
        }
    }

    /**
     * Get all sent webmention for a year and month
     *
     * @param string $year
     * @param string $month
     * @return array
     */
    public function getWebmentionTargets(string $year, string $month): array
    {
        FlowDebug::step('PanelHandler', '', 'getWebmentionTargets', 'info', '');

        try {
            [$in, $statusBindings] = $this->indieDb->inClause('status', [
                WebmentionOutgoingStatus::Sent,
                WebmentionIncomingStatus::Pending,
                WebmentionIncomingStatus::Blocked,
            ]);

            $result = $this->indieDb->select(
                table: 'webmentions_sent',
                fields: ['*'],
                where: "created_at LIKE :datestring AND status IN ({$in}) ORDER BY updated_at DESC",
                bindings: ['datestring' => $year . '-' . $month . '-%'] + $statusBindings,
            );

            if (is_null($result)) {
                FlowDebug::step('PanelHandler', '', 'getWebmentionTargets', 'info', 'No Results');
                return [];
            }

            $sources = [];
            foreach ($result->data as $webmention) {
                $host = parse_url($webmention->target_url, PHP_URL_HOST);

                $sourcePage = page('page://' . $webmention->page_uuid);
                if (!is_null($sourcePage)) {
                    $sourcePanelUrl = $sourcePage->panel()->url();
                    $sourceTitle = $sourcePage->title()->value();
                    $sourceUrl = $sourcePage->url();
                }

                $sources[] = [
                    'host' => $host,
                    'source_url' => $sourceUrl ?? '#',
                    'source_name' => $sourceTitle ?? 'unknown page',
                    'source_panel_url' => $sourcePanelUrl ?? '#',
                    'source_id' => $webmention->id,
                    'target_url' => $webmention->target_url,
                    'target_name' => !empty($webmention->target_name) ? $webmention->target_name : $host,
                    'target_avatar' => $webmention->target_avatar,
                    'updated_at' => $webmention->updated_at,
                    'status' => $webmention->status,
                    'blocked' => $webmention->blocked == 1,
                ];
            }

            FlowDebug::step('PanelHandler', '', 'getWebmentionTargets', 'info', 'targets', $sources);
            return $sources;
        } catch (Exception $e) {
            return [];
        }
    }


    public function getPostTargetUrlAndStatus($target, $page)
    {

        if ($target === 'mastodon' && $page->mastodonStatusUrl()->isNotEmpty()) {
            return ['url' => $page->mastodonStatusUrl()->value(), 'status' => 'success'];
        }

        if ($target === 'bluesky' && $page->blueskyStatusUrl()->isNotEmpty()) {
            $bluesky = new Bluesky();
            $bskUrl = $page->blueskyStatusUrl()->value();
            $url = (str_starts_with('at://', $bskUrl)) ? $bluesky->getDidFromUrl($bskUrl) : $bskUrl;
            return ['url' => $url, 'status' => 'success'];
        }

        return ['url' => null, 'status' => null];

        $outbox = $this->readOutbox($page);

        $posts = array_filter($outbox['posts'], function ($post) use ($target) {
            return $post['target'] === $target;
        });

        if (!$posts) {
            return ['url' => null, 'status' => null];
        }

        $firstEntry = reset($posts);
        return ['url' => $firstEntry['url'], 'status' => $firstEntry['status']] ?? ['url' => null, 'status' => null];
    }

    /**
     * Get all active services and enrich them with post data
     *
     * @param Page $page
     * @return array
     */
    public function getActiveServices(Page $page): array
    {
        $servicesConfig = $this->options->get('servicesConfig');

        $services = [];
        foreach ($servicesConfig as $service => $options) {
            if ($this->options->get($service . '.enabled', false) === true) {
                $storedData = $this->postHandler->getScheduledPostData($page, $service);

                $storedDataArray = [];
                if (is_null($storedData) === false) {
                    $storedDataArray = $storedData->toArray();
                }

                $postId = $storedDataArray['id'] ?? null;
                $externalId = $storedDataArray['external_id'] ?? null;
                $postUrl = $storedDataArray['post_url'] ?? null;
                $postContent = $storedDataArray['post_content'] ?? null;
                $postStatus = $storedDataArray['status'] ?? null;

                $newService = [
                    ...$options,
                    ...[
                        'postId' => $postId,
                        'postUrl' => $postUrl,
                        'status' => $postStatus,
                        'postContent' => $postContent,
                        'externalId' => $externalId,
                    ]
                ];

                if ($this->options->get($service . '.maxLength', 0) > $options['maxTextLength']) {
                    $newService['maxTextLength'] = $this->options->get($service . '.maxLength', 0);
                }

                $services[] = $newService;
            }
        }

        return $services;

        if (option('mauricerenck.indieConnector.mastodon.enabled', false)) {
            $postData = $this->getPostTargetUrlAndStatus('mastodon', $page);

            $services[] = [
                'name' => 'mastodon',
                'label' => 'Mastodon',
                'icon' => 'mastodon',
                'url' => $postData['url'],
                'status' => $postData['status']
            ];
        }

        if (option('mauricerenck.indieConnector.bluesky.enabled', false)) {
            $postData = $this->getPostTargetUrlAndStatus('bluesky', $page);

            if (!is_null($postData['url'])) {
                $bluesky = new Bluesky();
                $url = $bluesky->getUrlFromDid($postData['url']);
            } else {
                $url = null;
            }

            $services[] = [
                'name' => 'bluesky',
                'label' => 'Bluesky',
                'icon' => 'bluesky',
                'url' => $url,
                'status' => $postData['status']
            ];
        }

        return $services;
    }

    /**
     * Get field values for each service
     *
     * @param Page $page
     * @return array
     */
    public function getPostFieldValues(Page $page)
    {
        $services = $this->getActiveServices($page);

        // check if there are different texts
        $valueDiffs = count(array_unique(array_column($services, 'postContent')));
        if ($valueDiffs <= 1) {
            $serviceText = $services[0]['postContent'] ?? '';
            $values['defaultText'] = trim($serviceText);

            return $values;
        }

        $textFieldContent = '';
        $values = [];
        foreach ($services as $service) {
            if ($textFieldContent !== $service['postContent']) {
                $textFieldContent = $service['postContent'] ?? '';
                $key = $service['name'] . 'Text';
                $values[$key] = trim($textFieldContent);
            }
        }

        return $values;
    }

    /**
     * Get the custom service selection field item settings
     *
     * @param Page $page
     * @return array
     */
    public function getServiceItems(Page $page): array
    {
        $serviceItems = [];
        foreach ($this->getActiveServices($page) as $service) {
            $stats = $this->responseCollector->getMetricsForPost($service['name'], $service['postId']);

            $item = [
                'id' => $service['name'],
                'value' => $service['name'],
                'status' => $service['status'],
                'disabled' => $service['status'] === PostOutgoingStatus::Sent->value,
                'checked' => $service['status'] !== PostOutgoingStatus::Sent->value,
                'text' => $service['label'],
                'icon' => $service['icon'],
                'postUrl' => $service['postUrl'],
                'postId' => $service['postId'],
                'postContent' => $service['postContent'],
                'externalId' => $service['externalId'],
                'stats' => $stats
            ];

            $serviceItems[] = $item;
        }

        return $serviceItems;
    }

    /**
     * Get all fields for the post dialog
     *
     * @param Page $page
     * @return array
     */
    public function getServicesDialogFields(Page $page): array
    {
        $services = $this->getActiveServices($page);

        if (count($services) === 0) {
            return [
                [
                    'label' => 'Missing configuration',
                    'type' => 'info',
                    'theme' => 'notice',
                    'text' => 'To use this feature, you first have to configure post services like Mastodon or Bluesky in your config.php.',
                ]
            ];
        }

        // get the highest max length value from all active services
        $textMaxLength = max(array_column($services, 'maxTextLength'));

        // check if there are different texts
        $valueDiffs = count(array_unique(array_column($services, 'postContent')));
        $unsentServices = count(array_filter($services, fn($service) => $service['status'] != PostOutgoingStatus::Sent->value));

        if ($unsentServices > 0) {
            $fields = [];
            if ($valueDiffs <= 1) {
                $fields['defaultText'] = [
                    'label' => 'Post text',
                    'type' => 'textarea',
                    'buttons' => false,
                    'size' => 'small',
                    'maxlength' => $textMaxLength,
                    'required' => true,
                ];
            } else {
                foreach ($services as $service) {
                    $key = $service['name'] . 'Text';
                    $fields[$key] = [
                        'label' => $service['label'],
                        'type' => 'textarea',
                        'buttons' => false,
                        'size' => 'small',
                        'maxlength' => $textMaxLength,
                        'required' => true,
                    ];
                }
            }
        }

        $fields['services'] = [
            'type' => 'icPostStatus',
            'items' => $this->getServiceItems($page),
        ];

        return $fields;
    }

    private function mentionTypeToJsonType(string $type): string
    {
        switch ($type) {
            case 'like-of':
                return 'likes';
            case 'in-reply-to':
                return 'replies';
            case 'repost-of':
                return 'reposts';
            case 'mention-of':
                return 'mentions';
            case 'bookmark-of':
                return 'bookmarks';
            default:
                return 'mention';
        }
    }

    public function getResponseStats()
    {
        $data = $this->responseCollector->getResponseMetrics();
        FlowDebug::step('PanelHandler', '', 'getResponseStats', 'info', 'data', $data);

        $stats = [
            ['id' => 'services', 'value' => $data['registeredServices'], 'label' => 'Services', 'info' => $data['registeredServicesLabels']],
            ['id' => 'posts', 'value' => $data['registeredPosts'], 'label' => 'Posts'],
            ['id' => 'responses', 'value' => $data['registeredResponses'], 'label' => 'Responses'],
        ];

        if ($data['hasSynced'] === true) {
            $stats[] = ['id' => 'date', 'value' => $data['lastSync'], 'label' => 'Last synced', 'info' => 'click to sync'];
        } else {
            $stats[] = ['id' => 'nodate', 'value' => 'Never', 'label' => 'Last synced', 'info' => 'click to sync'];
        }

        return $stats;
    }

    public function getWebmentionStats(): array
    {
        $data = $this->webmentionHandler->getWebmentionMetrics();

        return [
            ['id' => 'received', 'value' => $data['received'], 'label' => 'Received'],
            ['id' => 'sent', 'value' => $data['sent'], 'label' => 'Sent'],
            ['id' => 'queued', 'value' => $data['pending'], 'label' => 'Queued', 'info' => 'click to sync'],
        ];
    }

    public function getPosts(): array
    {
        $posts = $this->postHandler->getFilteredPosts('status', PostOutgoingStatus::Sent->value);

        if (is_null($posts)) {
            return [];
        }

        $postList = [];
        foreach ($posts as $post) {
            $page = page('page://' . $post->page_uuid());
            $pageTitle = !is_null($page) ? $page->title()->value() : 'Unknown';
            $pagePanelUrl = !is_null($page) ? $page->panel()->url() : '#';
            $pagePageUrl = !is_null($page) ? $page->url() : '#';

            $responses = $this->indieDb->select(
                table: 'responses',
                fields: ['COUNT(id) as responses'],
                where: 'post_id = :postId',
                bindings: ['postId' => $post->id()]
            );

            $numResponses = $responses !== false ? $responses->first()->responses() : 0;

            $entry = [
                'id' => $post->id(),
                'postService' => $post->post_service(),
                'postContent' => $post->post_content() ?? '',
                'postUrl' => $post->post_url(),
                'pageTitle' => $pageTitle,
                'pagePanelUrl' => $pagePanelUrl,
                'pagePageUrl' => $pagePageUrl,
                'sentDate' => $post->sent_date(),
                'responses' => $numResponses,
                'active' => $post->active() == 1,
                'externalId' => $post->external_id()
            ];

            $postList[] = $entry;
        }

        return $postList;
    }
}
