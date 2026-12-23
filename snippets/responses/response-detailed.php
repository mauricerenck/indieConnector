<?php
switch ($response->type()) {
    case 'mention-of':
        $actionString = 'mentioned';
        break;
    case 'in-reply-to':
        $actionString = 'replied to';
        break;
    default:
        $actionString = '';
        break;
}
$classNames = $response->postId() === $response->parent() ? 'nested' : 'top';
?>
<li id="#<?= $response->id(); ?>" class="single-response detailed response-type_<?= $response->type(); ?> <?= $classNames; ?>">
    <img src="<?= $response->sourceAvatar(); ?>" alt="avatar of user @<?= $response->sourceHandle(); ?>">
    <span class="source">
        <span class="author"><?= $response->sourceName(); ?></span>
        <a href="<?= $response->sourceProfile(); ?>" rel="nofollow noindex">(@<?= $response->sourceHandle(); ?>)</a>
        <span class="action"><?= $actionString; ?></span>
    </span>
    <div class="content"><?= $response->content(); ?></div>
</li>