<?php
switch ($response->type()) {
    case 'like-of':
        $actionString = 'Liked by';
        break;
    case 'mention-of':
        $actionString = 'Mentioned';
        break;
    case 'repost-of':
        $actionString = 'Shared by';
        break;
    case 'in-reply-to':
        $actionString = 'Replied to';
        break;
    default:
        $actionString = '???';
        break;
}

?>
<li id="#<?= $response->id(); ?>" class="single-response short response-type_<?= $response->type(); ?>">
    <span class=""><?= $actionString; ?></span>
    <img src="<?= $response->sourceAvatar(); ?>" alt="avatar of user @<?= $response->sourceHandle(); ?>">
    <span>
        <?= $response->sourceName(); ?>
        <a href="<?= $response->sourceProfile(); ?>" rel="nofollow noindex">(@<?= $response->sourceHandle(); ?>)</a>
    </span>
</li>