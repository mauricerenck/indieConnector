<?php
$filteredResponses = (is_null($parentId)) ? $responses->filterBy('parent', 'in', $externalIds) : $responses->filterBy('parent', $parentId);
$classNames = (is_null($parentId)) ? 'top-list' : 'nested-list';
?>
<ul class="<?= $classNames; ?>">
    <?php
    foreach ($filteredResponses as $response) {
        snippet('ic/response/detailed', ['response' => $response]);
        snippet('ic/response/nested-list', ['responses' => $responses, 'externalIds' => $externalIds, 'parentId' => $response->externalId()]);
    }
    ?>
</ul>