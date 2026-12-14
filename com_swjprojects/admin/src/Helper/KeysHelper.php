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

namespace Joomla\Component\SWJProjects\Administrator\Helper;

use Joomla\CMS\Component\ComponentHelper;
use Joomla\CMS\User\User;

use function array_filter;
use function array_map;
use function array_unique;
use function array_values;
use function count;
use function defined;
use function explode;
use function random_int;
use function str_replace;

defined('_JEXEC') or die;

class KeysHelper
{
    /**
     * Key characters.
     *
     * @var  array
     *
     * @since  1.3.0
     */
    protected static $characters = null;

    /** Access to the licence register is required for every administrative key operation. */
    public static function can(User $user, string $action = 'view'): bool
    {
        return $user->authorise('keys.view', 'com_swjprojects')
            && ($action === 'view' || $user->authorise('keys.' . $action, 'com_swjprojects'));
    }

    /**
     * Method to generate key.
     *
     * @param   int  $length  Key length.
     *
     * @return  string  The key.
     *
     * @since  1.3.0
     */
    public static function generateKey($length = null): string
    {
        $secret     = '';
        $characters = self::getCharacters();
        $length     = (!empty($length)) ? $length
            : ComponentHelper::getParams('com_swjprojects')->get('key_length', 16);
        $lastIndex = count($characters) - 1;
        for ($i = 0; $i < $length; $i++) {
            $secret .= $characters[random_int(0, $lastIndex)];
        }

        return $secret;
    }

    /**
     * Method to key characters.
     *
     * @return  array  The key characters.
     *
     * @since  1.3.0
     */
    public static function getCharacters(): array
    {
        if (self::$characters === null) {
            // Get from params
            if ($characters = ComponentHelper::getParams('com_swjprojects')->get('key_characters')) {
                $characters = array_filter(array_map('trim', explode(',', $characters)), function ($element) {
                    return $element !== '';
                });
            }

            // Get default
            if (empty($characters)) {
                $characters = ['a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j', 'k', 'l', 'm', 'n', 'o', 'p', 'r', 's',
                    't', 'u', 'v', 'x', 'y', 'z', 'A', 'B', 'C', 'D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O',
                    'P', 'R', 'S', 'T', 'U', 'V', 'X', 'Y', 'Z', 0, 1, 2, 3, 4, 5, 6, 7, 8, 9];
            }

            self::$characters = array_values(array_unique($characters));
        }

        return self::$characters;
    }

    /**
     * Method to mask key.
     *
     * @param   string  $key  The key.
     *
     * @return  string  The key with mask.
     *
     * @since  1.3.0
     */
    public static function maskKey($key = null): string
    {
        $length  = iconv_strlen($key);
        $maskKey = '';
        $stars   = '';
        foreach (str_split($key) as $key => $symbol) {
            $mask    = ($key > 1 && $key < ($length - 4));
            $maskKey .= ($mask) ? '*' : $symbol;
            $stars .= ($mask) ? '*' : '';
        }

        $maskKey = str_replace($stars, '*****', $maskKey);

        return $maskKey;
    }
}
