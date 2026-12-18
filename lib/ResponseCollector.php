<?php

namespace mauricerenck\IndieConnector;

use Kirby\Toolkit\Collection;
use Kirby\Uuid\Uuid;

enum PostIncomingStatus: string
{
    case Received = 'RECEIVED';
    case Failed = 'FAILED';
    case Aborted = 'ABORTED';
    case Muted = 'MUTED';
}

class ResponseCollector
{
    protected OptionHandler $options;
    private IndieConnectorDatabase $indieDb;
    private array $services;

    public function __construct(
        ?OptionHandler $options = null,
        ?IndieConnectorDatabase $indieDatabase = null,
    ) {
        $this->options = $options ?? new OptionHandler();
        $this->indieDb = $indieDatabase ?? new IndieConnectorDatabase();
        $this->services = $this->options->get('servicesConfig');
    }

    /**
     * Collects all new responses
     *
     * @return void
     */
    public function collectNewResponses(): void
    {
        $currentTimestamp = time();
        $timeToFetchAfter = $currentTimestamp - $this->options->get('responses.ttl', 60) * 60;

        $posts = $this->indieDb->select(
            table: 'posts_sent',
            fields: ['id', 'post_url', 'post_service', 'fetch_retries'],
            where: 'status = :status AND last_fetched < :lastFetch AND fetch_retries <= 3',
            bindings: ['status' => PostOutgoingStatus::Sent->value, 'lastFetch' => $timeToFetchAfter],
            limit: $this->options->get('responses.limit', 10)
        );

        if ($posts === false || $posts->count() === 0) {
            return;
        }

        foreach ($this->services as $service) {
            if ($service['collectResponses'] !== true) {
                continue;
            }

            $class = $service['class'];
            $serviceClass = new $class();

            $servicePosts = $posts->filterBy('post_service', $service['name']);
            foreach ($servicePosts as $post) {
                $this->collectResponsesOfService($post, $serviceClass, $service['name']);
            }
        }

        return;
    }

    /**
     * Returns post metrics for the panel view
     *
     * @return array
     */
    public function getResponseMetrics(): array
    {
        $posts = $this->indieDb->select(
            table: 'posts_sent',
            fields: ['COUNT(id) as posts']
        );

        $responses = $this->indieDb->select(
            table: 'responses',
            fields: ['COUNT(id) as responses']
        );

        $lastSyncMastodon = $this->indieDb->select(
            table: 'mastodon_sync_state',
            fields: ['last_full_sync'],
            order: 'ORDER BY last_full_sync DESC'
        );

        $lastSyncBluesky = $this->indieDb->select(
            table: 'bluesky_sync_state',
            fields: ['last_full_sync'],
            order: 'ORDER BY last_full_sync DESC'
        );

        $lastSyncTime = 0;
        if ($lastSyncMastodon !== false && $lastSyncMastodon->count() > 0) {
            $lastSyncTime =  strtotime($lastSyncMastodon->first()->last_full_sync());
        }

        if ($lastSyncBluesky !== false && $lastSyncMastodon->count() > 0) {
            $unixtime =  strtotime($lastSyncMastodon->first()->last_full_sync());

            if ($unixtime > $lastSyncTime) {
                $lastSyncTime = $unixtime;
            }
        }

        $services = $this->options->get('servicesConfig');
        $registeredServices = 0;
        $serviceList = [];
        foreach ($services as $service) {
            if ($this->options->get($service['name'] . '.enabled', false) === true) {
                $registeredServices++;
                $serviceList[] = $service['label'];
            }
        }

        $lastSyncDateString = ($lastSyncTime === 0) ? '0' : date('U', $lastSyncTime);
        $registeredPosts = ($posts === false) ? 0 : $posts->first()->posts();
        $registeredResponses = ($responses === false) ? 0 : $responses->first()->responses();
        $registeredResponses = ($responses === false) ? 0 : $responses->first()->responses();

        return [
            'registeredServices' => $registeredServices,
            'registeredServicesLabels' => implode(' & ', $serviceList),
            'registeredPosts' => $registeredPosts,
            'registeredResponses' => $registeredResponses,
            'lastSync' => $lastSyncDateString,
            'hasSynced' => $lastSyncDateString !== '0',
        ];
    }

    /**
     * Returns the metrics for a single post
     *
     * returns likes, boosts etc.
     * returns an empty array if no data
     * @param string $service
     * @param string $postId
     * @return array
     */
    public function getMetricsForPost(string $service, string $postId): array
    {
        FlowDebug::step('ResponseCollector', $service, 'getMetricsForPost', 'info', 'postid', $postId);
        if (is_null($postId)) {
            return [
                'like-of' => 0,
                'mention-of' => 0,
                'repost-of' => 0,
                'in-reply-to' => 0,
            ];
        }

        $responses = $this->indieDb->select(
            table: "{$service}_sync_state",
            fields: ['*'],
            where: 'post_id = :postId',
            bindings: ['postId' => $postId]
        );

        FlowDebug::step('ResponseCollector', $service, 'getMetricsForPost', 'info', '$responses', $responses);
        if ($responses === false || $responses->count() === 0) {
            return [
                'like-of' => 0,
                'mention-of' => 0,
                'repost-of' => 0,
                'in-reply-to' => 0,
            ];
        }

        $stats = $responses->first();

        return [
            'like-of' => $stats->like_of(),
            'mention-of' => $stats->mention_of(),
            'repost-of' => $stats->repost_of(),
            'in-reply-to' => $stats->in_reply_to(),
        ];
    }

    /**
     * Fetches all stored responses for a single post
     *
     * @param string $postId
     * @return array
     */
    public function getResponsesForPost(string $postId): array
    {
        $responses = $this->indieDb->select(
            table: 'responses',
            fields: ['*'],
            where: 'post_id = :postId',
            bindings: ['postId' => $postId]
        );

        return $responses !== false ? $responses->toArray() : [];
    }

    /**
     * Get a single response by its external id given by the service
     *
     * @param string $externalId
     * @return ?Collection
     */
    public function getResponsesByExternalId(string $externalId): ?Collection
    {
        $responses = $this->indieDb->select(
            table: 'responses',
            fields: ['*'],
            where: 'external_id = :externalId',
            bindings: ['externalId' => $externalId]
        );

        return $responses !== false ? $responses : null;
    }

    /**
     * Mutes a single response
     *
     * Responses are not deleted, so they are not picked up again
     * @param string $responseId
     * @return bool
     */
    public function muteResponse(string $responseId): bool
    {
        return $this->indieDb->update(
            table: 'responses',
            values: ['status' => PostIncomingStatus::Muted->value],
            where: 'id = :responseId',
            bindings: ['responseId' => $responseId]
        );
    }

    /**
     * Blocks a user by its profile URL
     *
     * Mutes all existing responses
     * @param string $profileUrl
     * @return bool
     */
    public function blockProfile(string $profileUrl): bool
    {
        $blockResult = $this->indieDb->upsert(
            table: 'responses_blocked_profiles',
            values: ['url' => $profileUrl],
            uniqueField: 'url'
        );

        $this->indieDb->update(
            table: 'responses',
            values: ['status' => PostIncomingStatus::Muted->value],
            where: 'source_profile_url = :profileUrl',
            bindings: ['profileUrl' => $profileUrl]
        );

        return $blockResult;
    }

    /**
     * Fetches all responses for a post and stores them
     *
     * @param mixed $post
     * @param mixed $serviceClass
     * @param string $service
     * @return void
     */
    public function collectResponsesOfService(mixed $post, mixed $serviceClass, string $service): void
    {
        if (!$serviceClass->postExists($post->post_url())) {
            $this->increaseFailCount($post);
            return;
        }

        $storedResponses = $this->indieDb->select(
            table: 'responses',
            fields: ['external_id', 'response_type'],
            where: 'post_id = :postId',
            bindings: ['postId' => $post->id()]
        );

        $blockedProfiles = $this->indieDb->select(
            table: 'responses_blocked_profiles',
            fields: ['url']
        );
        $blockedProfileUrls = $blockedProfiles !== false ?  array_column($blockedProfiles->toArray(), 'url') : [];


        $syncStats = $this->indieDb->select(
            table: "{$service}_sync_state",
            fields: ['*'],
            where: 'post_id = :postId',
            bindings: ['postId' => $post->id()],
        );

        foreach ($serviceClass->getResponseTypes() as $responseType) {
            // create array of known ids so we can ignore them
            $storedResponsesByType = $storedResponses !== false
                ? $storedResponses->filterBy('response_type', $responseType)
                : false;

            $knownResponseIds = $storedResponsesByType !== false
                ? array_column($storedResponsesByType->toArray(), 'external_id')
                : [];

            // get the last sync state
            $responseTypeSyncState = $syncStats !== false ? $syncStats->first() : false;
            $responseTypeFieldName = str_replace('-', '_', $responseType);

            $responsesByType = $serviceClass->fetchResponseByType(
                postUrl: $post->post_url(),
                knownIds: $knownResponseIds,
                blockedProfiles: $blockedProfileUrls,
                responseType: $responseType,
                lastCount: $responseTypeSyncState ? $responseTypeSyncState->{$responseTypeFieldName}() : 0,
                lastFullSync: $responseTypeSyncState ? $responseTypeSyncState->last_full_sync() : 0
            );

            $responses = $responsesByType['responses'];
            $numberOfResponses = count($responses);

            $this->upsertSyncState(
                postId: $post->id(),
                service: $service,
                responseType: $responseType,
                count: $responsesByType['responseCount'],
                fullSync: $numberOfResponses > 0
            );

            if ($numberOfResponses === 0) {
                continue;
            }

            foreach ($responses['data'] as $response) {

                $responseData = [
                    'id' => Uuid::generate(),
                    'post_id' => $post->id(),
                    'external_id' => $response['externalId'],
                    'response_type' => $responseType,
                    'response_content' => $response['responseText'] ?? '',
                    'response_parent' => $response['responseParent'] ?? '',
                    'response_source' => $response['responseSource'] ?? '',
                    'source_url' => $response['responseUrl'] ?? '',
                    'source_handle' => $response['sourceHandle'] ?? '',
                    'source_name' => $response['sourceName'] ?? '',
                    'source_avatar' => $response['sourceAvatar'] ?? '',
                    'source_profile_url' => $response['sourceProfileUrl'] ?? '',
                    'status' => PostIncomingStatus::Received->value,
                    'created_at' => $response['responseDate'] ?? '',
                    'updated_at' => $response['responseDate'] ?? '',
                ];

                // store data
                $this->indieDb->insert(
                    table: 'responses',
                    values: $responseData
                );

                // propagate data via hook
                kirby()->trigger('indieConnector.response.received', $responseData);
            }
        }
    }

    /**
     * Updates or creates the sync states
     *
     * The sync states is used to determine if a sync is needed
     * @param string $postId
     * @param string $service
     * @param string $responseType
     * @param int $count
     * @param bool $fullSync
     * @return void
     */
    public function upsertSyncState(string $postId, string $service, string $responseType, int $count, bool $fullSync): void
    {
        $values = ['post_id' => $postId];

        $responseType = str_replace('-', '_', $responseType);
        $values[$responseType] = $count;

        if ($fullSync) {
            $values['last_full_sync'] = date('c', time());
        }

        $this->indieDb->upsert(
            table: "{$service}_sync_state",
            values: $values,
            uniqueField: 'post_id'
        );
    }


    // TODO
    public function convertToWebmentionHookData($responses)
    {
        $sourceBaseUrl = $this->getSourceBaseUrl();

        $data = [];
        foreach ($responses as $response) {
            $targetPage = $this->getPageByUuid($response->page_uuid);

            if (is_null($targetPage)) {
                continue;
            }

            $data[] = [
                'id' => $response->id,
                'page_uuid' => 'page://' . $response->page_uuid,
                'type' => $response->response_type,
                'target' => $targetPage->url(),
                'source' => $sourceBaseUrl . $response->id,
                'published' => $response->response_date,
                'title' => $response->response_type,
                'content' => $response->response_text,
                'service' => $response->response_source,
                'author' => [
                    'type' => 'card',
                    'name' => $response->author_name,
                    'avatar' => $response->author_avatar,
                    'url' => $response->author_url,
                ],
            ];
        }

        return $data;
    }

    /**
     * Increases the fetch_retries count of the post
     *
     * If it is higher than 3 this post will not be collected anymore
     * @param mixed $post
     * @return void
     */
    public function increaseFailCount(mixed $post): void
    {
        $oldCount = $post->fetch_retries() || 0;
        $newCount = $oldCount + 1;

        $this->indieDb->update(
            table: 'posts_sent',
            values: ['fetch_retries' => $newCount],
            where: 'id = :post_id',
            bindings: ['post_id' => $post->id()]
        );
    }


    // TODO
    public function getSingleResponse($responseId)
    {
        $response = $this->indieDb->select(
            table: 'queue_responses',
            fields: ['*'],
            where: 'id = "' . $responseId . '"'
        )->first();
        return $response;
    }


    protected function getSourceBaseUrl(): string
    {
        return kirby()->url() . '/indieconnector/response/';
    }

    protected function getPageByUuid(string $uuid): ?object
    {
        return page('page://' . $uuid);
    }
}
