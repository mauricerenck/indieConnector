<?php

namespace mauricerenck\IndieConnector;

use Exception;

class QueueHandler
{
    protected OptionHandler $options;
    private IndieConnectorDatabase $indieDb;
    private WebmentionHandler $receiver;

    public function __construct(
        ?OptionHandler $options = null,
        private ?IndieConnectorDatabase $indieDatabase = null,
        private ?WebmentionHandler $webmentionHandler = null,
    ) {
        $this->options = $options ?? new OptionHandler();
        $this->indieDb = $indieDatabase ?? new IndieConnectorDatabase();
        $this->webmentionHandler = $webmentionHandler ?? new WebmentionHandler();
        // $this->queueEnabled = $queueEnabled ?? option('mauricerenck.indieConnector.queue.enabled', false);
        // $this->retries = $retries ?? option('mauricerenck.indieConnector.queue.retries', 5);
    }

    // public function queueEnabled(): bool
    // {
    //     return $this->queueEnabled;
    // }

    // INFO: this is done when receiving webmentions
    //     public function queueWebmention(string $sourceUrl, string $targetUrl)
    //     {
    //         $mentionDate = $this->indieDb->getFormattedDate();
    //
    //         try {
    //             $uniqueHash = md5($targetUrl . $sourceUrl . $mentionDate);
    //
    //             $sourceHost = parse_url($sourceUrl, PHP_URL_HOST);
    //             $kirbyHost = kirby()->environment()->host();
    //
    //             $sourceService = 'webmention';
    //             if ($sourceHost === $kirbyHost) {
    //                 $path = parse_url($sourceHost, PHP_URL_PATH);
    //                 $pathParts = explode('/', $path);
    //
    //                 if ($pathParts[0] === 'indieconnector' && isset($pathParts[2])) {
    //                     $responseCollector = new ResponseCollector();
    //                     $response = $responseCollector->getSingleResponse($pathParts[2]);
    //                     $sourceService = $response->response_source;
    //                 }
    //             }
    //
    //             $this->indieDb->insert(
    //                 'queue',
    //                 [
    //                     'id' => $uniqueHash,
    //                     'source_url' => $sourceUrl,
    //                     'target_url' => $targetUrl,
    //                     'queue_status' => 'queued',
    //                     'source_service' => $sourceService
    //                 ]
    //             );
    //         } catch (Exception $e) {
    //             echo 'Could not queue webmention: ', $e->getMessage(), "\n";
    //             return;
    //         }
    //     }


    /**
     * Processes $limit incoming webmentions from the queue
     *
     * @param int $limit = 10
     * @return void
     */
    public function processIncomingWebmentionQueue(int $limit = 10): void
    {
        try {

            if ($this->options->get('queue.webmentions.incoming', false) === false) {
                return;
            }

            $queuedWebmentions = $this->indieDb->select(
                table: 'webmentions_received',
                fields: ['id'],
                where: 'status = :queue_status',
                bindings: ['queue_status' => WebmentionIncomingStatus::Pending->value],
                limit: $limit
            );

            if ($queuedWebmentions === false || $queuedWebmentions->count() === 0) {
                return;
            }

            foreach ($queuedWebmentions as $webmention) {
                $this->webmentionHandler->processIncomingWebmention($webmention->id());
            }
        } catch (Exception $e) {
            FlowDebug::step('QueueHandler', '', 'processIncomingWebmentionQueue', 'error', 'could not process queue', [$e]);
            return;
        }
    }

    /**
     * Processes $limit outgoint webmentions from the queue
     *
     * @param int $limit = 10
     * @return void
     */
    public function processOutgoingWebmentionQueue(int $limit = 10): void
    {
        try {

            if ($this->options->get('queue.webmentions.outgoing', false) === false) {
                return;
            }

            $queuedWebmentions = $this->indieDb->select(
                table: 'webmentions_sent',
                fields: ['id', 'target_url', 'source_url', 'page_uuid'],
                where: 'status = :queue_status',
                bindings: ['queue_status' => WebmentionOutgoingStatus::Pending->value],
                limit: $limit
            );

            if ($queuedWebmentions === false || $queuedWebmentions->count() === 0) {
                return;
            }

            foreach ($queuedWebmentions as $webmention) {
                FlowDebug::step('QueueHandler', '', 'processOutgoingWebmentionQueue', 'info', '$webmention', $webmention);
                $this->webmentionHandler->sendSingleWebmention(
                    targetUrl: $webmention->target_url(),
                    sourceUrl: $webmention->source_url(),
                    pageUuid: $webmention->page_uuid()
                );
            }
        } catch (Exception $e) {
            FlowDebug::step('QueueHandler', '', 'processOutgoingWebmentionQueue', 'error', 'could not process queue', [$e]);
            return;
        }
    }



    public function processQueue(int $limit = 0)
    {
        $queue = $this->getQueuedItems($limit);

        if (empty($queue)) {
            return;
        }

        $processedItems = [];
        foreach ($queue as $mention) {
            $processedItems[] = $this->processQueueItem($mention);
        }

        return $processedItems;
    }

    public function getQueuedItems(int $limit = 0, bool $includeFailed = false)
    {
        $queueStatus = $includeFailed ? 'failed' : 'queued,error';
        return $this->indieDb->select(
            table: 'queue',
            fields: ['id', 'source_url', 'target_url', 'retries', 'queue_status', 'process_log', 'source_service'],
            where: 'WHERE queue_status IN (:queue_status)',
            bindings: ['queue_status' => $queueStatus],
            limit: $limit
        );
    }

    public function getAndProcessQueuedItem(string $id)
    {

        $mention = $this->indieDb->select(
            'queue',
            ['id', 'source_url', 'target_url', 'retries', 'queue_status'],
            'WHERE id = :id',
            bindings: ['id' => $id]
        )->first();

        if (empty($mention)) {
            return ['id' => $id, 'queue_status' => 'confusion', 'process_log' => 'Entry not found', 'retries' => 0];
        }

        return $this->processQueueItem($mention);
    }

    public function processQueueItem($mention)
    {
        $sourceUrl = $mention->source_url();
        $targetUrl = $mention->target_url();
        $mentionId = $mention->id();
        $retries =  0;

        if (!is_null($mention->retries())) {
            $retries = is_string($mention->retries()) ? (int)$mention->retries() : $mention->retries()->toInt();
        }

        if ($retries >= $this->retries) {
            $this->indieDb->update(
                table: 'queue',
                values: ['queue_status' => 'failed', 'process_log' => 'max retries reached'],
                where: 'id = :id',
                bindings: ['id' => $mentionId]
            );

            return ['id' => $mentionId, 'queue_status' => 'failed', 'process_log' => 'max retries reached', 'retries' => $retries];
        }

        $result = $this->receiver->processWebmention($sourceUrl, $targetUrl);

        switch ($result['status']) {
            case 'success':
                $this->indieDb->delete(
                    table: 'queue',
                    where: ['id' => $mentionId]
                );
                return ['id' => $mentionId, 'queue_status' => 'success', 'process_log' => 'done', 'retries' => $retries];

            case 'error':
                $this->indieDb->update(
                    table: 'queue',
                    values: ['queue_status' => 'error', 'process_log' => $result['message'], 'retries' => $retries + 1],
                    where: 'id = :id',
                    bindings: ['id' => $mentionId]
                );

                return ['id' => $mentionId, 'queue_status' => 'error', 'process_log' => $result['message'], 'retries' => $retries + 1];
        }

        return ['id' => $mentionId, 'queue_status' => $result['status'], 'process_log' => $result['message'], 'retries' => $retries + 1];
    }

    public function deleteQueueItem(string $id)
    {
        return $this->indieDb->delete('queue', ['id' => $id]);
    }

    public function cleanQueue(string $status)
    {
        $acceptableStatus = ['queued', 'error', 'failed'];
        if (!in_array($status, $acceptableStatus) || empty($status)) {
            return [];
        }

        return $this->indieDb->delete('queue', ['queue_status' => $status]);
    }
}
