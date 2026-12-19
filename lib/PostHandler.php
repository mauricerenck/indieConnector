<?php

namespace mauricerenck\IndieConnector;

use Kirby\Cms\Page;
use Kirby\Http\Remote;
use Kirby\Content\Field;
use Kirby\Uuid\Uuid;
use Kirby\Toolkit\Collection;

use Exception;


enum PostOutgoingStatus: string
{
    case Scheduled = "SCHEDULED";
    case Pending = 'PENDING';
    case Sent = 'SENT';
    case Failed = 'FAILED';
    case Aborted = 'ABORTED';
}

class PostHandler
{
    protected OptionHandler $options;
    private PageHandler $pageHandler;
    private IndieConnectorDatabase $indieDb;
    protected UrlHandler $urlHandler;

    public function __construct(
        ?OptionHandler $options = null,
        ?IndieConnectorDatabase $indieDatabase = null,
        ?PageHandler $pageHandler = null,
        ?UrlHandler $urlHandler = null,
    ) {
        $this->options = $options ?? new OptionHandler();
        $this->indieDb = $indieDatabase ?? new IndieConnectorDatabase();
        $this->pageHandler = $pageHandler ?? new PageHandler();
        $this->urlHandler = $urlHandler ?? new UrlHandler();
    }

    /**
     * Creates posts for all configured services
     *
     * @param Page $page
     * @return void
     */
    public function createPosts(Page $page): void
    {
        try {
            if (!$this->preconditionsMet($page)) {
                return;
            }

            $pageUuid = $page->uuid()->id();
            $services = $this->options->get('servicesConfig');

            foreach ($services as $service => $default) {

                // only send if service is enabled
                if ($this->options->get($service . '.enabled', false) === false) {
                    continue;
                }

                if ($this->alreadySentToService($pageUuid, $service) === false) {
                    $postData = $this->collectPostData($page, $service);

                    $class = $default['class'];
                    $serviceClass = new $class();
                    $post = $serviceClass->sendPost(
                        postText: $postData['postText'],
                        images: $postData['attachments'],
                        language: $postData['language'],
                    );

                    if ($post !== false) {
                        $this->addToSentPosts($pageUuid, $post);
                    }
                }
            }
        } catch (Exception $e) {
            FlowDebug::step('posts', '', 'createPosts', 'error', '', $e);
            return;
        }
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
     * Creates posts for all configured services
     *
     * @param Page $page
     * @param string $service
     * @param string $postText
     * @return void
     */
    public function sendOrSchedulePost(Page $page, string $service, string $postText): void
    {
        FlowDebug::step('posts', '', 'sendOrSchedulePost', 'info', '', [$page,  $service,  $postText]);
        try {

            if ($this->preconditionsMet(page: $page, ignoreStatus: true) === false) {
                return;
            }

            $pageUuid = $page->uuid()->id();
            $serviceConfigs = $this->options->get('servicesConfig');

            // only send if service is enabled
            if ($this->options->get($service . '.enabled', false) === false) {
                return;
            }

            if ($this->alreadySentToService($pageUuid, $service) === false) {
                // update the outbox
                $this->addPost(
                    pageUuid: $pageUuid,
                    postService: $service,
                    postContent: $postText,
                    postUrl: '',
                    externalId: '',
                    status: PostOutgoingStatus::Scheduled
                );

                // if the page is a draft, we will not send immediately and stop here
                // the page status changed hook will fire later on
                if ($page->status() == 'draft') {
                    return;
                }


                // the page is already published, we can send the post right away

                // still going this route to collect data,
                // this will include the updated text
                $postData = $this->collectPostData($page, $service);

                $class = $serviceConfigs[$service]['class'];
                $serviceClass = new $class();
                $post = $serviceClass->sendPost(
                    postText: $postData['postText'],
                    images: $postData['attachments'],
                    language: $postData['language'],
                );

                if ($post !== false) {
                    $this->addToSentPosts($pageUuid, $post);
                }
            }
        } catch (Exception $e) {
            FlowDebug::step('posts', '', 'createPosts', 'error', '', $e);
            return;
        }
    }

    /**
     * Reply to a post
     *
     * @param string $replyToId
     * @param string $postText
     * @param string $service
     * @return void
     */
    public function replyToPost(string $replyToId, string $postText, string $service): void
    {
        FlowDebug::step('posts', '', 'replyToPost', 'info', '', [$replyToId,  $service,  $postText]);
        try {
            if ($this->options->get($service . '.enabled', false) === false) {
                return;
            }

            $serviceConfigs = $this->options->get('servicesConfig');
            $class = $serviceConfigs[$service]['class'];
            $serviceClass = new $class();

            $serviceClass->replyToPost(
                replyToId: $replyToId,
                postText: $postText,
            );
        } catch (Exception $e) {
            FlowDebug::step('posts', '', 'replyToPost', 'error', '', $e);
            return;
        }
    }

    public function addPostFromService(Page $page, string $postUrl, string $service)
    {
        FlowDebug::step('PostHandler', '', 'addPostFromService', 'info', '', [$page, $postUrl, $service]);
        // only set if service is enabled
        if ($this->options->get($service . '.enabled', false) === false) {
            return;
        }

        $serviceConfigs = $this->options->get('servicesConfig');
        $class = $serviceConfigs[$service]['class'];
        $serviceClass = new $class();

        $postData = $serviceClass->getPost(postUrl: $postUrl);

        // no post data retreived
        if ($postData === false) {
            return;
        }

        $this->addPost(
            pageUuid: $page->uuid()->id(),
            externalId: $postData['id'],
            postContent: $postData['content'],
            postUrl: $postUrl,
            postService: $service,
            status: PostOutgoingStatus::Sent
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
     * Collects all the data needed for a specific service to post to
     *
     * @param Page $page
     * @param string $service for example 'mastodon'
     * @return array
     */
    public function collectPostData(Page $page, string $service): array
    {
        $scheduledData = $this->getScheduledPostData($page, $service);
        $messageBody = !is_null($scheduledData) ? $scheduledData->post_content() : null;

        $maxLength = $this->options->get($service . '.maxLength', 500);
        $language = $this->getPostLanguage();
        $postUrl = $this->getPostUrl($page, $language);
        $hashTags = $this->getPostTags($page);
        $postText = $this->getTextFieldContent($page, $language);

        if (is_null($messageBody) || empty($messageBody)) {
            $messageBody = $this->buildPostText(
                maxLength: $maxLength,
                text: $postText,
                hashtags: $hashTags,
                url: $postUrl
            );
        }

        $imageAttachments = $this->getImages($page);

        return [
            'postText' => $messageBody,
            'attachments' => $imageAttachments,
            'language' => $language,
        ];
    }

    /**
     * Collects aready stored post data
     *
     * @param Page $page
     * @param string $service for example 'mastodon'
     * @return mixed
     */
    public function getScheduledPostData(Page $page, string $service): mixed
    {
        $posts = $this->getPosts($page->uuid()->id());
        $post = $posts->filterBy('post_service', $service);

        if (!$post || $post->count() === 0) {
            return null;
        }

        return $post->first();
    }

    /**
     * Returns all sent posts
     *
     * @return mixed
     */
    public function getFilteredPosts(string $field, mixed $value): mixed
    {
        $posts = $this->getAllPosts();
        $results = $posts->filterBy($field, $value);

        if (!$results || $results->count() === 0) {
            return null;
        }

        return $results;
    }


    /**
     * Stores the data if a post has been created on a sevice
     *
     * @param string $pageUuid
     * @param ?array $postData
     * @return void
     */
    public function addToSentPosts(string $pageUuid, ?array $postData): void
    {
        FlowDebug::step('posts', $pageUuid, 'addToSentPosts', 'info', '', $postData);
        if ($postData === false) {
            return;
        }

        $this->addPost(
            pageUuid: $pageUuid,
            externalId: $postData['id'],
            postContent: $postData['text'],
            postUrl: $postData['uri'],
            postService: $postData['target'],
            status: PostOutgoingStatus::Sent
        );
    }

    /**
     * Checks if a post for a specific service already exists
     *
     * @param string $pageUuid
     * @param string $service
     * @return bool
     */
    public function alreadySentToService(string $pageUuid, string $service): bool
    {

        $posts = $this->getPosts($pageUuid);

        if (!$posts) {
            FlowDebug::step('posts', $pageUuid, 'alreadySentToTarget', 'info', 'no posts');
            return false;
        }

        if ($posts->count() === 0) {
            FlowDebug::step('posts', $pageUuid, 'alreadySentToTarget', 'info', 'no posts');
            return false;
        }

        $servicePost = $posts->filterBy('post_service', $service)->first();
        FlowDebug::step('posts', $pageUuid, 'alreadySentToTarget', 'info', '$servicePost', $servicePost);
        if (!$servicePost || $servicePost->count() === 0) {
            FlowDebug::step('posts', $pageUuid, 'alreadySentToTarget', 'info', 'no post for service');
            return false;
        }

        // check if post is scheduled
        if ($servicePost->status() == PostOutgoingStatus::Scheduled->value) {
            FlowDebug::step('posts', $pageUuid, 'alreadySentToTarget', 'info', 'scheduled');
            return false;
        }

        // check if post is still pending
        if ($servicePost->status() == PostOutgoingStatus::Pending->value) {
            FlowDebug::step('posts', $pageUuid, 'alreadySentToTarget', 'info', 'pending');
            return false;
        }

        FlowDebug::step('posts', $pageUuid, 'alreadySentToTarget', 'info', 'already sent');
        return true;
    }

    /**
     * Checks if a page fullfills a the criteray to create a post
     *
     * @param Page $page
     * @return bool
     */
    public function preconditionsMet(Page $page, ?bool $ignoreStatus = false): bool
    {
        if (!$this->pageHandler->pageFullfillsCriteria($page, 'post', $ignoreStatus)) {
            FlowDebug::step('posts', '', 'preconditionsMet', 'info', 'pageFullfillsCriteria');
            return false;
        }

        if ($this->urlHandler->isLocalUrl($page->url())) {
            FlowDebug::step('posts', '', 'preconditionsMet', 'info', 'isLocalUrl');
            return false;
        }

        if (!$this->pageHandler->pageHasEnabledExternalPosting($page)) {
            FlowDebug::step('posts', '', 'preconditionsMet', 'info', 'pageHasEnabledExternalPosting');
            return false;
        }

        FlowDebug::step('posts', '', 'preconditionsMet', 'okay', 'okay');
        return true;
    }

    /**
     * Combines the text, url and hashtags to a post text
     *
     * Takes into consideration how long a text can be and trims it
     * Keeps markdown if configured, otherwise removes it
     * Tries to cut after a single word not within
     * @param int $maxLength
     * @param string $text
     * @param ?array $hashtags = []
     * @param ?string $url = null
     * @param ?string $ellipsis = '…'
     * @return ?string
     */
    public function buildPostText(int $maxLength, string $text, ?array $hashtags = [], ?string $url = null, ?string $ellipsis = '…'): ?string
    {
        FlowDebug::step('posts', '', 'buildPostText', 'info', 'data', [$text, $hashtags, $url]);
        $protectedLines = [];

        if ($url !== null && $url !== '') {
            $protectedLines[] = $url;
        }

        if (is_array($hashtags)) {
            $protectedLines[] = implode(' ', $hashtags);
        }

        $text = $this->options->get('post.keepMarkdown', false)
            ? $text
            : strip_tags(kirby()->kirbytext($text));

        $text = substr(trim($text), 0, $maxLength);

        $trimmed = strlen($text) > $maxLength;
        $protected = implode("\n", $protectedLines);
        $suffix = $protected !== '' && $text !== ''
            ? "\n" . $protected
            : $protected;


        // when text already trimmed, put ellipsis into calculation
        $textBudget = $trimmed
            ? $maxLength - strlen($suffix) - strlen($ellipsis)
            : $maxLength - strlen($suffix);

        if (strlen($text) <= $textBudget) {
            return $text . $suffix;
        }

        $keepLength = max(0, $textBudget);
        $trimmedText = substr($text, 0, $keepLength);
        $trimmedText = preg_replace('/\s+\S*$/u', '', $trimmedText) ?? $trimmedText; // Prefer ending at a word boundary.

        return rtrim($trimmedText) . $ellipsis . $suffix;
    }


    /**
     * Gets all images of the configured image field
     *
     * @param Page $page
     * @return ?Field
     */
    public function getImages(Page $page): ?Field
    {
        $imageField = $this->options->get('post.imagefield', false);
        if ($imageField) {
            $images = $page->$imageField();

            if ($images->exists() === false || $images->isEmpty()) {
                return null;
            }

            return $images;
        }

        return null;
    }

    /**
     * Returns the post language
     *
     * Checks for a configured prefered language or a kirby default language
     * returns null if no language is configured at all
     * @return ?string
     */
    public function getPostLanguage(): ?string
    {
        $language = null;

        if ($preferedLanguage = $this->options->get('post.prefereLanguage', false)) {
            return $preferedLanguage;
        }

        if ($defaultLanguage = kirby()->defaultLanguage()) {
            return $defaultLanguage->code();
        }

        return $language;
    }

    /**
     * Returns the URL to add to the post
     *
     * Skips URL if configured globally or for template
     * Gets the URL of a page for a the post language
     * Uses the permalink URL if configured
     * @param Page $page
     * @param ?string $language
     * @return string
     */
    public function getPostUrl(Page $page, ?string $language): string
    {
        if ($this->options->get('post.skipUrl', false) === true) {
            return '';
        }

        $normalizedIntendedTemplate = strtolower($page->intendedTemplate()->name());
        if (in_array($normalizedIntendedTemplate, $this->options->get('post.skipUrl', []))) {
            return '';
        }

        if (!is_null($page->icSkipUrl()) && $page->icSkipUrl()->isTrue()) {
            return '';
        }

        $url = $page->url($language);

        if ($this->options->get('post.usePermalinkUrl', false)) {
            $url = $page->permalink();
        }

        return $url;
    }

    /**
     * Returns all tags for the post
     *
     * Reads the tags from the configured tags field
     * Prepends a hash
     * @param Page $page
     * @return array
     */
    public function getPostTags(Page $page): array
    {
        $opt_tagsField = $this->options->get('post.tagsfield', null);
        if (is_null($opt_tagsField)) {
            return [];
        }

        if (empty($opt_tagsField)) {
            return [];
        }

        $lowercaseTagField = strtolower($opt_tagsField);

        if ($page->{$lowercaseTagField}()->isEmpty()) {
            return [];
        }

        $tags = $page->{$lowercaseTagField}()->split();

        return array_map(fn($tag): string => '#' . $tag, $tags);
    }

    /**
     * Returns the text field content for the post
     *
     * Loops through all configured fields
     * Returns content of the first filled field it finds
     * Falls back to the title of no content was found
     * @param Page $page
     * @param ?string $language
     * @return string
     */
    public function getTextFieldContent(Page $page, ?string $language): string
    {
        $textFields = $this->options->get('post.textfields', ['description']);

        $pageOfLanguage = !$language ? null : $page->translation($language);
        $content = !is_null($pageOfLanguage) ? $pageOfLanguage->content() : $page->content()->toArray();

        if (is_array($textFields)) {
            foreach ($textFields as $field) {
                $lowercaseField = strtolower($field);
                if (isset($content[$lowercaseField]) && !empty($content[$lowercaseField])) {
                    return $content[$lowercaseField];
                }
            }
        }

        $field = $textFields;
        if (!is_array($textFields) && isset($content[$field]) && !empty($content[$field])) {
            return $content[$field];
        }

        return isset($content['title']) ? $content['title'] : '';
    }

    /**
     * Creates and returns a Kirby Request
     *
     * This is used for easier unit testing, as we can mock this
     * @param $url string
     * @return Remote
     */
    protected function request(string $url, array $params): Remote
    {
        return Remote::request($url, $params);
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
}
