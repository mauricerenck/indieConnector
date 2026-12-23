<h2>Reponses</h2>
<?php if ($responses = $page->icGetResponses()): ?>
    <?php $shortReactions = $responses['responses']->filterBy('type', 'not in', ['mention-of', 'in-reply-to']) ?>
    <?php foreach ($shortReactions as $response): ?>
        <?php snippet('ic/response/short', ['response' => $response]); ?>
    <?php endforeach ?>

    <?php $detailedReactions = $responses['responses']->filterBy('type', 'in', ['mention-of', 'in-reply-to']) ?>
    <?php snippet('ic/response/nested-list', ['responses' => $detailedReactions, 'externalIds' => $responses['externalIds'], 'parentId' => null]); ?>

<?php endif ?>