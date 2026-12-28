<?php

/**
 * @package       SW JProjects
 * @version       2.9.0-dev7
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 */

defined('_JEXEC') or die;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\Component\SWJProjects\Site\Service\AgentPrompt;

$prompt = AgentPrompt::render(
    $displayData['item'],
    ComponentHelper::getParams('com_swjprojects'),
    $displayData['documentationLinks'],
    $displayData['relatedLinks'],
    $displayData['release'] ?? null
);
if ($prompt === '') {
    return;
}

$assets  = Factory::getApplication()->getDocument()->getWebAssetManager();
$options = ['version' => 'auto', 'relative' => true];
$assets->registerAndUseScript('com_swjprojects.agent-prompt', 'com_swjprojects/agent-prompt.js', $options, ['type' => 'module']);
$assets->registerAndUseStyle('com_swjprojects.agent-prompt', 'com_swjprojects/agent-prompt.css', $options);
$label = htmlspecialchars(Text::_('COM_SWJPROJECTS_AI_PROMPT_COPY'), ENT_QUOTES, 'UTF-8');
?>
<button type="button" class="btn btn-outline-primary me-2 mb-2" data-swj-agent-prompt
        aria-haspopup="dialog" title="<?php echo $label; ?>">
    <i class="fas fa-copy" aria-hidden="true"></i> <?php echo Text::_('COM_SWJPROJECTS_AI_PROMPT_BUTTON'); ?>
</button>
<dialog class="swj-agent-prompt rounded shadow border p-3" aria-label="<?php echo $label; ?>">
    <div class="d-flex align-items-start gap-2 mb-2">
        <span class="small flex-grow-1" role="status"
              data-copied="<?php echo htmlspecialchars(Text::_('COM_SWJPROJECTS_AI_PROMPT_COPIED'), ENT_QUOTES, 'UTF-8'); ?>"
              data-manual="<?php echo htmlspecialchars(Text::_('COM_SWJPROJECTS_AI_PROMPT_MANUAL'), ENT_QUOTES, 'UTF-8'); ?>"></span>
        <button type="button" class="btn-close" aria-label="<?php echo Text::_('JCLOSE'); ?>"></button>
    </div>
    <textarea readonly rows="5" class="form-control form-control-sm" aria-label="<?php echo $label; ?>"><?php
        echo htmlspecialchars($prompt, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    ?></textarea>
</dialog>
