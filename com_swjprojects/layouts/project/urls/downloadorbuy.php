<?php

/**
 * @package       SW JProjects
 * @version       2.8.0
 * @Author        Sergey Tolkachyov
 * @copyright     Copyright (c) 2018 - 2025 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 * @link          https://web-tolk.ru
 * @since         1.0.0
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/**
 * @var array  $displayData
 * @var object $item Project or visible version.
 */
$item     = $displayData['item'];
$compact  = !empty($displayData['compact']);
$download = !empty($item->download) && (!empty($item->can_download) || $item->download_type === 'free');

if ($download) {
    $link  = $item->download;
    $title = Text::_('COM_SWJPROJECTS_DOWNLOAD');
    $icon  = 'fa-download';
    $class = $displayData['downloadClass'] ?? 'btn btn-dark';
} elseif ($item->download_type === 'paid' && $item->payment->get('link')) {
    $link  = $item->payment->get('link');
    $title = Text::_('COM_SWJPROJECTS_BUY');
    $icon  = 'fa-shopping-basket';
    $class = 'btn btn-success';
} else {
    return;
}

$attributes = [
    'class'             => $compact ? $class : 'btn btn-success me-2 mb-2',
    'data-btn-download' => true,
];

if (empty($item->download_login) && ($download || !$compact)) {
    $attributes['target'] = '_blank';
}

if (!$compact) {
    $title = '<i class="fas ' . $icon . '"></i> ' . $title;
}

echo HTMLHelper::link(htmlspecialchars($link, ENT_QUOTES, 'UTF-8', false), $title, $attributes);
