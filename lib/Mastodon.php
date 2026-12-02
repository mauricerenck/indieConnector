<?php

namespace mauricerenck\IndieConnector;

use Exception;
use Kirby\Http\Remote;
use Kirby\Filesystem\F;
use Kirby\Toolkit\V;
use Kirby\Cms\Page;
use Kirby\Cms\Files;
use Kirby\Content\Field;

class Mastodon
{
    protected OptionHandler $options;

    public function __construct(
        ?OptionHandler $options = null,
        private ?Outbox $outbox = null,
    ) {
        FlowDebug::step('mastodon', '', '__construct', 'info');
        $this->options = $options ?? new OptionHandler();
        // $this->outbox = $outbox ?? new Outbox();
    }

    public function sendPost(string $postText, ?Field $images = null, ?string $language = null): mixed
    {
        FlowDebug::step('mastodon', '', 'sendPost', 'info');

        $opt_enabled = $this->options->get('mastodon.enabled', false);
        $opt_token = $this->options->get('mastodon.bearer', false);
        $opt_instanceUrl = $this->options->get('mastodon.instanceUrl', false);

        if ($opt_enabled === false) {
            FlowDebug::step('mastodon', '', 'opt_enabled', 'info', '$opt_enabled');
            return false;
        }

        if ($opt_token === false) {
            FlowDebug::step('mastodon', '', 'opt_token', 'info', '$opt_token');
            throw new Exception('No Mastodon app password set');
        }

        if ($opt_instanceUrl === false) {
            FlowDebug::step('mastodon', '', 'opt_instanceUrl', 'info', '$opt_instanceUrl');
            throw new Exception('No Mastodon Instance set');
        }

        try {
            $requestBody = [
                'status' => $postText,
                'visibility' => 'public',
            ];

            // if a prefered language is set, add it to payload
            if (!is_null($language)) {
                $requestBody['language'] = $language;
            }

            // prepare updload images
            $mediaIds = $this->prepareAndUploadImages($images);

            FlowDebug::step('mastodon', '', 'media', 'info', 'mediaIds', $mediaIds);
            if (count($mediaIds) > 0) {
                $requestBody['media_ids'] = $mediaIds;
            }

            $response = Remote::request($opt_instanceUrl . '/api/v1/statuses', [
                'method' => 'POST',
                'headers' => [
                    'Authorization: Bearer ' . $opt_token,
                    'Content-Type: application/json',
                    'User-Agent: IndieConnector/1.0 (+' . site()->url() . ')'
                ],
                'data' => json_encode($requestBody),
            ]);

            $result = $response->json();
            FlowDebug::step('mastodon', '', 'result', 'info', '$result', $result);

            $url = $result['url'] ?? null;
            $id = $result['id'] ?? null;

            return [
                'id' => $id,
                'uri' => $url,
                'text' => $postText,
                'status' => 200,
                'target' => 'mastodon'
            ];
        } catch (Exception $e) {
            FlowDebug::step('mastodon', '', 'send', 'error', '', [$e, $postText, $language, $images]);
            return false;
        }
    }

    public function prepareAndUploadImages(Field $images): array
    {
        FlowDebug::step('mastodon', '', 'prepareAndUploadImages', 'info');
        $opt_resizeImages = $this->options->get('mastodon.resizeImages', 0);
        $opt_altField = $this->options->get('mastodon.post.imagealtfield', 'alt');

        $mediaIds = [];
        foreach ($images->toFiles()->limit(4) as $image) {
            FlowDebug::step('mastodon', '', 'prepareAndUploadImages', 'info', 'image', $image);
            if (is_null($image)) {
                continue;
            }

            if ($opt_resizeImages !== 0) {
                $resizedImage = $image->resize($opt_resizeImages);
                $resizedImage->base64(); // this forces kirby to generate the image

                if (F::exists($resizedImage->root())) {
                    $image = $resizedImage;
                }
            }

            $imagePath = $image->root();
            $imageAlt = $image->{$opt_altField}()->isNotEmpty() ? $image->{$opt_altField}()->value() : '';
            $mediaId = $this->uploadImage($imagePath, $imageAlt);

            if (!$mediaId) {
                continue;
            }

            $mediaIds[] = $mediaId;
        }

        return $mediaIds;
    }

    public function uploadImage(string $imagePath, string $imageAlt)
    {
        FlowDebug::step('mastodon', '', 'uploadImage', 'info');
        $opt_instanceUrl = $this->options->get('mastodon.instanceUrl', false);
        $opt_token = $this->options->get('mastodon.bearer', false);

        try {
            if (!F::exists($imagePath)) {
                return false;
            }

            // Verwende das ursprünglich übergebene Bild direkt
            // (Die Größenoptimierung können wir später hinzufügen wenn nötig)
            $optimizedImagePath = $imagePath;

            // 2) CURLFile erzeugen
            $cfile = curl_file_create(
                $optimizedImagePath,
                mime_content_type($optimizedImagePath),
                basename($optimizedImagePath)
            );

            // 3) cURL-Request mit verbesserter Kompatibilität
            $url = rtrim($opt_instanceUrl, '/') . '/api/v2/media';
            $ch = curl_init($url);

            curl_setopt_array($ch, [
                CURLOPT_POST           => true,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_POSTFIELDS     => [
                    'file' => $cfile,
                    'description' => $imageAlt
                ],
                CURLOPT_HTTPHEADER     => [
                    'Authorization: Bearer ' . $opt_token,
                    'Accept: application/json',
                    'User-Agent: IndieConnector/2 (+' . site()->url() . ')',
                    'Expect:',  // verhindert "100-continue"-Handshake
                ],
            ]);

            $responseBody = curl_exec($ch);
            $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);

            // 4) Erfolg prüfen und ID zurückgeben
            if (!in_array($httpCode, [200, 202]) || empty($responseBody)) {
                return false;
            }

            $responseData = json_decode($responseBody, true);
            return $responseData['id'] ?? false;
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public function getResponses(string $postUrl, string $type, array $knownIds): array
    {
        $opt_enabled = $this->options->get('mastodon.enabled', false);

        if (!$opt_enabled) {
            return [];
        }

        try {
            list($urlHost, $postId) = $this->getPostUrlData($postUrl);

            if (is_null($urlHost) || is_null($postId)) {
                return [];
            }

            $response = $this->paginateResponses($urlHost, $postId, $type, null);
            $entries = $response['data'];

            if ($this->responsesIncludeKnownId($entries, $knownIds)) {
                return $entries;
            }

            while ($response['next'] !== null) {
                $response = $this->paginateResponses($urlHost, $postId, $type, $response['next']);
                $entries = [...$entries, ...$response['data']];

                // if there is a known Id in the loop set next to null to stop it
                if ($this->responsesIncludeKnownId($response['data'], $knownIds)) {
                    $response['next'] = null;
                }
            }

            return $entries;
        } catch (Exception $e) {
            throw new Exception($e->getMessage());
        }
    }

    public function getPostUrlData(string $postUrl): array
    {
        if (!V::url($postUrl)) {
            return [
                null,
                null
            ];
        }

        $urlHost = parse_url($postUrl, PHP_URL_HOST);
        $urlPath = parse_url($postUrl, PHP_URL_PATH);
        $pathElements = explode('/', $urlPath);
        $postId = end($pathElements);

        if (empty($postId)) {
            $postId = null;
        }

        return [
            $urlHost,
            $postId
        ];
    }

    public function paginateResponses(string $host, $postId, $type, $cursor)
    {
        switch ($type) {
            case 'like-of':
                $endpoint = 'favourited_by';
                break;
            case 'repost-of':
                $endpoint = 'reblogged_by';
                break;
            case 'in-reply-to':
                $endpoint = 'context';
                break;
            default:
                $endpoint = null;
                break;
        }

        if (is_null($endpoint)) {
            return [
                'data' => [],
                'next' => null
            ];
        }

        try {
            $url = ($cursor) ?  $cursor : $host . '/api/v1/statuses/' . $postId . '/' . $endpoint . '?limit=1';
            $response = Remote::get($url);

            if ($response->code() !== 200) {
                return [
                    'data' => [],
                    'next' => null
                ];
            }

            $json = $response->json();
            $headers = $response->headers();

            switch ($type) {
                case 'in-reply-to':
                    $data = isset($json['descendants']) ? $json['descendants'] : [];
                    break;
                default:
                    $data = isset($json) ? $json : [];
            }

            return [
                'data' => $data,
                'next' => isset($headers['link']) ? $this->extractMastodonNextPageUrl($headers['link']) : null
            ];
        } catch (Exception $e) {
            return [
                'data' => [],
                'next' => null
            ];
        }
    }

    public function extractMastodonNextPageUrl($link)
    {
        $matches = [];
        preg_match('/<([^>]+)>; rel="next"/', $link, $matches);

        return $matches[1] ?? null;
    }

    public function postExists(string $postUrl): bool
    {
        $response = Remote::get($postUrl);
        if ($response->code() == 404) {
            return false;
        }
        return true;
    }

    public function fetchMastodonPostText(string $postUrl)
    {
        $response = Remote::get($postUrl, [
            'headers' => ['Accept: application/activity+json']
        ]);

        if ($response->code() === 200) {
            $data = json_decode($response->content(), true);
            return $data['content'];
        }
        return null;
    }

    /*
         * Check the list and return bool, we will filter out the entry later we just
         * want to stop the pagination at this point
        */
    public function responsesIncludeKnownId($responses, $knownIds): bool
    {
        return (!empty(array_intersect(array_column($responses, 'id'), $knownIds)));
    }

    public function fetchResponseByType(string $postUrl, array $knownIds, string $type)
    {
        switch ($type) {
            case 'like-of':
                return $this->getLikes(knownIds: $knownIds, postUrl: $postUrl);
                break;
            case 'repost-of':
                return $this->getReposts(knownIds: $knownIds, postUrl: $postUrl);
                break;
            case 'in-reply-to':
                return $this->getReplies(knownIds: $knownIds, postUrl: $postUrl);
                break;
            default:
                return [];
                break;
        }
    }

    public function getLikes(array $knownIds, string $postUrl)
    {
        $favs = $this->getResponses($postUrl, 'like-of', $knownIds);

        if (count($favs) === 0) {
            return [];
        }

        $latestId = $favs[0]['id'];
        $likeQueueData = [];

        foreach ($favs as $fav) {
            if (!in_array($fav['id'], $knownIds)) {
                $likeQueueData[] = [
                    'postUrl' => $postUrl,
                    'responseId' => $fav['id'],
                    'responseType' => 'like-of',
                    'responseSource' => 'mastodon',
                    'responseDate' => $this->currentDateTime(),
                    'responseText' => '',
                    'responseUrl' => $postUrl, // 'response_url' likes don't have a url, use post url instead
                    'authorId' => $fav['id'],
                    'authorName' => $fav['display_name'],
                    'authorUsername' => $fav['username'],
                    'authorAvatar' => $fav['avatar_static'],
                    'authorUrl' => $fav['url'],
                ];
            } else {
                break;
            }
        }

        return [
            'latestId' => $latestId,
            'data' => $likeQueueData,
        ];
    }

    public function getReposts(array $knownIds, string $postUrl)
    {
        $reposts = $this->getResponses($postUrl, 'repost-of', $knownIds);

        if (count($reposts) === 0) {
            return [];
        }

        $latestId = $reposts[0]['id'];
        $repostQueueData = [];

        foreach ($reposts as $repost) {
            if (!in_array($repost['id'], $knownIds)) {
                $repostQueueData[] = [
                    'postUrl' => $postUrl,
                    'responseId' => $repost['id'],
                    'responseType' => 'repost-of',
                    'responseSource' => 'mastodon',
                    'responseDate' => $this->currentDateTime(),
                    'responseText' => '',
                    'responseUrl' => $postUrl,
                    'authorId' => $repost['id'],
                    'authorName' => $repost['display_name'],
                    'authorUsername' => $repost['username'],
                    'authorAvatar' => $repost['avatar_static'],
                    'authorUrl' => $repost['url'],
                ];
            } else {
                break;
            }
        }

        return [
            'latestId' => $latestId,
            'data' => $repostQueueData,
        ];
    }

    public function getReplies(array $knownIds, string $postUrl)
    {
        $replies = $this->getResponses($postUrl, 'in-reply-to', $knownIds);

        if (count($replies) === 0) {
            return [];
        }

        list($_urlHost, $postId) = $this->getPostUrlData($postUrl);
        $latestId = $replies[0]['id'];
        $replyQueueData = [];

        foreach ($replies as $reply) {
            if (!in_array($reply['id'], $knownIds)) {
                if ($reply['in_reply_to_id'] === $postId && $reply['visibility'] === 'public') {
                    $replyQueueData[] = [
                        'postUrl' => $postUrl,
                        'responseId' => $reply['id'],
                        'responseType' => 'in-reply-to',
                        'responseSource' => 'mastodon',
                        'responseDate' => $reply['created_at'],
                        'responseText' => $reply['content'],
                        'responseUrl' => $reply['url'],
                        'authorId' => $reply['account']['id'],
                        'authorName' => $reply['account']['display_name'],
                        'authorUsername' => $reply['account']['username'],
                        'authorAvatar' => $reply['account']['avatar_static'],
                        'authorUrl' => $reply['account']['url'],
                    ];
                }
            } else {
                break;
            }
        }

        return [
            'latestId' => $latestId,
            'data' => $replyQueueData,
        ];
    }
    /*
        * this class helps with testing date stuff as we can hand in a fixed date
        */
    public function currentDateTime($dateTime = null)
    {
        return $dateTime ?? date('Y-m-d H:i:s');
    }
}
