<?php

/**
 * @package SW JProjects
 * @version 2.8.0
 */

defined('_JEXEC') or die;

use Joomla\CMS\Language\Text;

$item  = $displayData['item'];
$intro = trim(strip_tags($item->introtext ?? ''));
?>
<article class="project col mb-3 mb-md-0 shadow-hover">
    <div class="card h-100">
        <div class="card-body">
            <h2 class="h6 fw-bold"><?php echo htmlspecialchars($item->title, ENT_QUOTES, 'UTF-8'); ?></h2>
            <?php if ($intro !== '') : ?>
                <p><?php echo nl2br(htmlspecialchars(mb_strimwidth($intro, 0, 250, '...'), ENT_QUOTES, 'UTF-8')); ?></p>
            <?php endif; ?>
        </div>
        <footer class="card-footer btn-group bg-white border-0 d-flex">
            <a href="<?php echo htmlspecialchars($item->link, ENT_QUOTES, 'UTF-8'); ?>" class="btn btn-primary text-white">
                <?php echo Text::_('COM_SWJPROJECTS_MORE'); ?>
            </a>
        </footer>
    </div>
</article>
