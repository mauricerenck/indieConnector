<?php

namespace mauricerenck\IndieConnector;

use Kirby\Content\Content;
use Kirby\Toolkit\Collection;
use Kirby\Toolkit\Obj;
use Kirby\Toolkit\Str;


class FrontendHandler
{
    protected OptionHandler $options;
    protected PostHandler $postHandler;
    protected ResponseCollector $responseCollector;

    public function __construct(
        ?OptionHandler $options = null,
        ?PostHandler $postHandler = null,
        ?ResponseCollector $responseCollector = null,
    ) {
        $this->options = $options ?? new OptionHandler();
        $this->postHandler = $postHandler ?? new PostHandler();
        $this->responseCollector = $responseCollector ?? new ResponseCollector();
    }

    public function getResponsesForPage(string $pageUuid): array
    {
        $posts = $this->postHandler->getPosts($pageUuid);

        if (is_null($posts)) {
            return [];
        }

        $posts = $posts->filterBy('status', PostOutgoingStatus::Sent->value);

        if (is_null($posts)) {
            return [];
        }

        $responseList = [];
        $externalIds = [];
        foreach ($posts as $post) {
            $externalIds[] = $post->external_id();

            $responses = $this->responseCollector->getResponsesForPost($post->id());
            if (count($responses) === 0) {
                continue;
            }

            $responseList = [];
            foreach ($responses as $response) {

                if ($response->status() !== PostIncomingStatus::Received->value) {
                    continue;
                }

                $responseList[] = new Obj([
                    'id' => $response->id(),
                    'postId' => $response->post_id(),
                    'externalId' => $response->external_id(),
                    'service' => $response->response_source(),
                    'type' => $response->response_type(),
                    'content' => $response->response_content(),
                    'parent' => $response->response_parent() ?? $post->external_id(),

                    'sourceHandle' => $response->source_handle(),
                    'sourceName' => $response->source_name(),
                    'sourceAvatar' => $response->source_avatar(),
                    'sourceUrl' => $response->source_url(),
                    'sourceProfile' => $response->source_profile_url(),
                ]);
            };
        }

        return [
            'posts' => $posts,
            'externalIds' => $externalIds,
            'responses' => new Collection($responseList)
        ];
    }

    public function getPostUrls(string $pageUuid): Collection
    {
        $services = [];
        $posts = $this->postHandler->getPosts($pageUuid);
        if (is_null($posts) || $posts->count() === 0) {
            return new Collection($services);
        }

        $posts = $posts->filterBy('status', PostOutgoingStatus::Sent->value);
        if ($posts->count() === 0) {
            return new Collection($services);
        }

        foreach ($posts as $post) {
            $postService = Str::slug($post->post_service());
            $services[] = new Content([
                'service' => $postService,
                'url' => $post->post_url()
            ]);
        }

        return new Collection($services);
    }
}
