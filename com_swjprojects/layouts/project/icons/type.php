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

use Joomla\CMS\Language\Text;

/** @var array{item: object} $displayData */
$item = $displayData['item'];
$type = $item->joomla ? $item->joomla->get('type') : '';

if (!in_array($type, ['component', 'file', 'language', 'library', 'module', 'package', 'plugin', 'template'], true)) {
    return;
}

$label = htmlspecialchars(Text::_('COM_SWJPROJECTS_JOOMLA_TYPE_' . strtoupper($type)), ENT_QUOTES, 'UTF-8');
?>
<span class="badge bg-light text-dark" title="<?php echo $label; ?>"><?php echo $label; ?></span>
