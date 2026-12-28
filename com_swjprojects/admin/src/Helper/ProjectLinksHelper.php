<?php

/**
 * @package       SW JProjects
 * @version       2.8.0
 * @Author        Sergey Tolkachyov
 * @copyright  Copyright (c) 2018 - 2026 Sergey Tolkachyov. All rights reserved.
 * @license       GNU/GPL3 http://www.gnu.org/licenses/gpl-3.0.html
 * @link          https://web-tolk.ru
 * @since         2.7.0
 */

namespace Joomla\Component\SWJProjects\Administrator\Helper;

defined('_JEXEC') or die;

use Joomla\Registry\Registry;

use function array_key_exists;
use function array_values;
use function is_array;
use function is_object;
use function is_string;
use function json_decode;
use function json_encode;
use function json_last_error;
use function preg_replace;
use function strtolower;
use function trim;

use const JSON_ERROR_NONE;
use const JSON_UNESCAPED_SLASHES;
use const JSON_UNESCAPED_UNICODE;

class ProjectLinksHelper
{
    /**
     * Component parameter name for shared link type descriptors.
     *
     * @since  2.7.0
     */
    public const PARAM_LINK_TYPES = MaintainerLinksHelper::PARAM_LINK_TYPES;

    /**
     * Default shared link types.
     *
     * @return  array
     *
     * @since  2.7.0
     */
    public static function getDefaultTypes(): array
    {
        return MaintainerLinksHelper::getDefaultTypes();
    }

    /**
     * Get normalized component-level shared link types.
     *
     * @param   Registry|null  $params  Component params.
     *
     * @return  array
     *
     * @since  2.7.0
     */
    public static function getTypes(?Registry $params = null): array
    {
        return MaintainerLinksHelper::getTypes($params);
    }

    /**
     * Normalize raw subform data into code-keyed link types.
     *
     * @param   mixed  $types  Raw types.
     *
     * @return  array
     *
     * @since  2.7.0
     */
    public static function normalizeTypes($types): array
    {
        return MaintainerLinksHelper::normalizeTypes($types);
    }

    /**
     * Normalize legacy fixed-key URL maps and typed project link rows into one list shape.
     *
     * @param   mixed  $links  Raw project links.
     *
     * @return  array
     *
     * @since  2.7.0
     */
    public static function normalizeLinks($links): array
    {
        $links = self::toArray($links);

        if (!is_array($links)) {
            return [];
        }

        if (self::containsTypedRows($links)) {
            return self::normalizeTypedRows($links);
        }

        return self::normalizeLegacyMap($links);
    }

    /** A translated documentation destination takes precedence over the shared one. */
    public static function forLanguage($links, string $language): array
    {
        $visible    = [];
        $translated = false;
        foreach (self::normalizeLinks($links) as $link) {
            if (isset($link['language']) && $link['language'] !== $language) {
                continue;
            }

            if ($link['type'] === 'documentation' && isset($link['language'])) {
                $translated = true;
            }
            $visible[] = $link;
        }

        if (!$translated) {
            return $visible;
        }

        return array_values(array_filter(
            $visible,
            static fn (array $link): bool => $link['type'] !== 'documentation' || isset($link['language'])
        ));
    }

    /** Convert the pre-dev6 documentation setting when a project is opened for editing. */
    public static function translatedDocumentation(array $metadata, string $language): ?array
    {
        $source = $metadata['documentation_source'] ?? 'project';
        if (!in_array($source, ['category', 'article'], true)) {
            return null;
        }

        return [
            'type'     => 'documentation',
            'title'    => '',
            'source'   => $source,
            $source    => (int) ($metadata['documentation_' . $source] ?? 0),
            'language' => $language,
        ];
    }

    /**
     * Convert links to JSON using the typed list shape.
     *
     * @param   mixed  $links  Raw project links.
     *
     * @return  string
     *
     * @since  2.7.0
     */
    public static function toJson($links): string
    {
        $json = json_encode(
            array_values(self::normalizeLinks($links)),
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        );

        return is_string($json) ? $json : '[]';
    }

    /**
     * Detect typed rows from stored JSON lists or Joomla subform POST arrays.
     *
     * @param   array  $links  Raw project links.
     *
     * @return  bool
     *
     * @since  2.7.0
     */
    protected static function containsTypedRows(array $links): bool
    {
        foreach ($links as $link) {
            if (is_object($link)) {
                return true;
            }

            if (!is_array($link)) {
                continue;
            }

            if (array_key_exists('type', $link) || array_key_exists('title', $link) || array_key_exists('value', $link)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Normalize typed project link rows.
     *
     * @param   array  $links  Raw typed rows.
     *
     * @return  array
     *
     * @since  2.7.0
     */
    protected static function normalizeTypedRows(array $links): array
    {
        $normalized = [];

        foreach ($links as $link) {
            $link = self::normalizeLink($link);

            if ($link !== null) {
                $normalized[] = $link;
            }
        }

        return $normalized;
    }

    /**
     * Normalize the public 2.6.2 fixed-key URL map into typed project link rows.
     *
     * @param   array  $links  Legacy fixed-key URL map.
     *
     * @return  array
     *
     * @since  2.7.0
     */
    protected static function normalizeLegacyMap(array $links): array
    {
        $normalized = [];

        foreach ($links as $type => $value) {
            if (is_array($value) || is_object($value)) {
                continue;
            }

            $link = self::normalizeLink(['type' => $type, 'value' => $value]);

            if ($link !== null) {
                $normalized[] = $link;
            }
        }

        return $normalized;
    }

    /**
     * Normalize one link row.
     *
     * @param   mixed  $link  Raw link.
     *
     * @return  array|null
     *
     * @since  2.7.0
     */
    public static function normalizeLink($link): ?array
    {
        if (is_object($link)) {
            $link = (array) $link;
        }

        if (!is_array($link)) {
            return null;
        }

        $type   = self::normalizeCode($link['type'] ?? '');
        $source = $type === 'documentation' ? ($link['source'] ?? 'url') : 'url';
        if ($type === '' || !in_array($source, ['url', 'category', 'article'], true)) {
            return null;
        }

        // Hidden subform controls are posted too. Only persist the selected destination.
        $row = ['type' => $type, 'title' => trim((string) ($link['title'] ?? ''))];
        if ($source === 'url') {
            $row['value'] = trim((string) ($link['value'] ?? ''));
            if ($row['value'] === '') {
                return null;
            }
        } else {
            $row['source'] = $source;
            $row[$source]  = (int) ($link[$source] ?? 0);
            if ($row[$source] < 1) {
                return null;
            }
        }

        $language = $link['language'] ?? '*';
        if ($type === 'documentation' && $language !== '*' && $language !== '') {
            $row['language'] = $language;
        }

        return $row;
    }

    /**
     * Convert raw input to an array when possible.
     *
     * @param   mixed  $value  Raw value.
     *
     * @return  mixed
     *
     * @since  2.7.0
     */
    protected static function toArray($value)
    {
        if ($value instanceof Registry) {
            return $value->toArray();
        }

        if (is_string($value)) {
            $value = trim($value);

            if ($value === '') {
                return [];
            }

            $decoded = json_decode($value, true);

            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }

            return (new Registry($value))->toArray();
        }

        if (is_object($value)) {
            return (array) $value;
        }

        return $value;
    }

    /**
     * Normalize link type codes.
     *
     * @param   mixed  $code  Raw code.
     *
     * @return  string
     *
     * @since  2.7.0
     */
    protected static function normalizeCode($code): string
    {
        return preg_replace('/[^a-z0-9_-]/', '', strtolower(trim((string) $code)));
    }
}
