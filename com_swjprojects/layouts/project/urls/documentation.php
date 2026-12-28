<?php

/**
 * @package       SW JProjects
 * @version       2.8.0
 * @Author        Sergey Tolkachyov
 * @copyright  Copyright (c) 2018 - 2026 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 * @link          https://web-tolk.ru
 * @since         1.0.0
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\Component\SWJProjects\Site\Service\DocumentationLink;

/** @var array{item: object} $displayData */
foreach ($displayData['documentationLinks'] ?? DocumentationLink::resolved($displayData['item']) as $row) {
    $label        = $row['title'] !== '' ? $row['title'] : 'COM_SWJPROJECTS_DOCUMENTATION';
    $title        = '<i class="fas fa-file-alt"></i> ' . htmlspecialchars(Text::_($label), ENT_QUOTES, 'UTF-8');
    $link_attribs = [
        'class' => 'btn btn-outline-info me-2 mb-2',
    ];

    echo HTMLHelper::link($row['url'], $title, $link_attribs);
}
