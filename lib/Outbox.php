<?php

namespace mauricerenck\IndieConnector;

use Exception;
use Kirby\Toolkit\Collection;
use Kirby\Data\Json;
use Kirby\Uuid\Uuid;
use Kirby\Http\Url;

use Throwable;

class Outbox
{
    private $outboxVersion = 3;
    private IndieConnectorDatabase $indieDb;
    protected OptionHandler $options;

    public function __construct(
        private ?string $outboxFilename = null,
        ?IndieConnectorDatabase $indieDatabase = null,
        ?OptionHandler $options = null,
    ) {
        $this->options = $options ?? new OptionHandler();
        $this->indieDb = $indieDatabase ?? new IndieConnectorDatabase();

        $this->outboxFilename =
            $outboxFilename ?? option('mauricerenck.indieConnector.send.outboxFilename', 'indieConnector.json');
    }



    /**
     * Adds a post to the outbox
     *
     * @param string $pageUuid the uuid->id() of the page
     * @param string $postContent the text of the post
     * @param string $postUrl the full URL of the post
     * @param string $postService mastodon or bluesky
     * @param PostOutgoingStatus $status
     * @return void
     */
    public function addPost(string $pageUuid, string $externalId, string $postContent, string $postUrl, string $postService, PostOutgoingStatus $status): void
    {
        FlowDebug::step('outbox', $pageUuid, 'addPost', 'info', '', $postUrl);

        $existingPost = null;
        $existingPosts = $this->getPosts($pageUuid);
        if (is_null($existingPosts) === false) {
            $existingPost = $existingPosts->filterBy('post_service', $postService)->first();
        }

        FlowDebug::step('outbox', $pageUuid, 'addPost', 'info', '$existingPost', $existingPost);

        if (is_null($existingPost) === false) {
            $this->indieDb->update(
                table: 'posts_sent',
                values: [
                    'external_id' => $externalId,
                    'post_content' => $postContent,
                    'post_url' => $postUrl,
                    'status' => $status->value,
                ],
                where: 'id = :postId',
                bindings: ['postId' => $existingPost->id]
            );

            return;
        }

        $uuid = $this->createUuid();
        $this->indieDb->insert(
            table: 'posts_sent',
            values: [
                'id' => $uuid,
                'external_id' => $externalId,
                'page_uuid' => $pageUuid,
                'post_content' => $postContent,
                'post_service' => $postService,
                'post_url' => $postUrl,
                'last_fetched' => 0,
                'active' => true,
                'status' => $status->value,
            ]
        );
    }


    public function setPostActiveState(bool $activeState, string $postId): void
    {
        try {
            $this->indieDb->update(
                table: "posts_sent",
                values: [
                    'active' => $activeState ? 1 : 0,
                ],
                where: 'id = :postId',
                bindings: ['postId' => $postId]
            );
        } catch (Exception $e) {
            FlowDebug::step('outbox', $postId, 'setPostActiveState', 'error', '', $e);
        }
    }

    /**
     * Gets all posts of a page
     *
     * @param string $pageUuid the uuid->id() of the page
     * @return ?Collection
     */
    public function getPosts(string $pageUuid): ?Collection
    {
        try {
            FlowDebug::step('posts', $pageUuid, 'getPosts', 'info');

            $posts = $this->indieDb->select(
                table: 'posts_sent',
                fields: ['*'],
                where: 'page_uuid = :pageUuid',
                bindings: [
                    'pageUuid' => $pageUuid
                ]
            );

            FlowDebug::step('outbox', $pageUuid, 'getPosts', 'info', 'posts', $posts);
            return $posts;
        } catch (Exception $e) {
            FlowDebug::step('outbox', $pageUuid, 'getPosts', 'error', '', $e);
            return null;
        }
    }

    /**
     * Gets all posts
     *
     * @return ?Collection
     */
    public function getAllPosts(): ?Collection
    {
        try {
            FlowDebug::step('posts', '', 'getAllPosts', 'info');

            $posts = $this->indieDb->select(
                table: 'posts_sent',
                fields: ['*']
            );

            FlowDebug::step('outbox', '', 'getPosts', 'info', 'posts', $posts);
            return $posts;
        } catch (Exception $e) {
            FlowDebug::step('outbox', '', 'getPosts', 'error', '', $e);
            return null;
        }
    }

    /**
     * Creates a UUID
     *
     * This is a wrapper for easier testing
     * @return string UUID of the webmention or false
     */
    protected function createUuid(): string
    {
        $id = Uuid::generate();
        FlowDebug::step('outbox', '', 'outbox:createUuid', 'info', 'created new uuid', $id);

        return $id;
    }

    /* OLD VERSION */



    public function getVersion($outbox)
    {
        if (!isset($outbox['version'])) {
            return 1;
        }

        return $outbox['version'];
    }

    public function create($page): array
    {
        $data = [
            'version' => $this->outboxVersion,
            'webmentions' => [],
            'posts' => [],
        ];

        $this->write($data, $page);
        return $data;
    }

    public function convertProcessedUrlsToV2($processedUrls)
    {
        $processedUrlsV2 = [];
        foreach ($processedUrls as $url) {
            $processedUrlsV2[] = !is_array($url)
                ? [
                    'url' => $url,
                    'date' => date('Y-m-d H:i:s'),
                    'status' => 'success',
                    'retries' => 0,
                ]
                : $url;
        }

        return $processedUrlsV2;
    }

    public function convertToV2($outbox)
    {
        $convertedOutbox = [
            'version' => $this->outboxVersion,
            'webmentions' => $this->convertProcessedUrlsToV2($outbox),
            'posts' => [],
        ];
        return $convertedOutbox;
    }

    public function read($page): array
    {
        $outboxFile = $page->file($this->outboxFilename);

        if (is_null($outboxFile)) {
            return $this->create($page);
        }

        if (!$outboxFile->exists()) {
            return $this->create($page);
        }

        $outbox = Json::read($outboxFile->root());

        if ($this->getVersion($outbox) === 1) {
            return $this->convertToV2($outbox);
        }

        // fix for outbox format mismatch
        if (count($outbox['webmentions']) > 0 && !isset($outbox['webmentions'][0]['url'])) {
            $outbox['webmentions'] = $this->convertProcessedUrlsToV2($outbox['webmentions']);
        }

        return $outbox;
    }

    public function write($outboxData, $page)
    {
        $outboxFile = $page->file($this->outboxFilename);
        $filePath = is_null($outboxFile) ? $page->root() . '/' . $this->outboxFilename : $outboxFile->root();

        Json::write($filePath, $outboxData);
    }

    public function getExternalPostByNetwork($page, string $network)
    {
        $outbox = $this->read($page);
        $posts = $outbox['posts'];

        $posts = array_filter($outbox['posts'], function ($post) use ($network) {
            return $post['target'] === $network;
        });

        $firstEntry = reset($posts);
        return $firstEntry ?? null;
    }
}
