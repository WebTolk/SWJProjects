<?php

/**
 * @package SW JProjects
 * @version 2.8.0
 */

namespace Joomla\Component\SWJProjects\Administrator\Traits;

\defined('_JEXEC') or die;

trait ProtectCounterTrait
{
    // Joomla updates all loaded columns. Never overwrite an increment or debit made after load().
    private function storeWithoutCounter(string $column, bool $updateNulls): bool
    {
        if (empty($this->id)) {
            return parent::store($updateNulls);
        }

        $value = $this->$column;
        unset($this->$column);

        try {
            return parent::store($updateNulls);
        } finally {
            $this->$column = $value;
        }
    }
}
