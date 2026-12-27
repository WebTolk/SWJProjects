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

namespace Joomla\Component\SWJProjects\Site\Model;

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\Model\BaseDatabaseModel;
use Joomla\Component\SWJProjects\Administrator\Helper\VersionHelper;
use Joomla\Component\SWJProjects\Administrator\Service\VersionArchive;
use Joomla\Component\SWJProjects\Site\Helper\KeysHelper;
use Joomla\Component\SWJProjects\Site\Service\UpdateDownload;
use Joomla\Component\SWJProjects\Site\Service\VersionResolver;
use Joomla\Component\SWJProjects\Site\Service\ViewAccess;
use Joomla\Database\DatabaseDriver;
use Joomla\Database\ParameterType;
use Joomla\Filesystem\File;
use Joomla\Utilities\ArrayHelper;

use function defined;
use function implode;
use function is_array;
use function is_numeric;
use function mime_content_type;

class DownloadModel extends BaseDatabaseModel
{
    /**
     * Version object.
     *
     * @var  object
     *
     * @since  1.0.0
     */
    protected $_version = null;

    /**
     * Version id by project id.
     *
     * @var  int
     *
     * @since  1.0.0
     */
    protected $_versionID = null;

    /**
     * Project id by element.
     *
     * @var  int
     *
     * @since  1.0.0
     */
    protected $_projectID = null;

    /**
     * Method to auto-populate the model state.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    protected function populateState()
    {
        $app = Factory::getApplication('site');

        // Set request states
        $this->setState('version.id', $app->getInput()->getInt('version_id', 0));
        $this->setState('project.id', $app->getInput()->getInt('project_id', 0));
        $this->setState('project.element', $app->getInput()->get('element', ''));
        $this->setState('download.signature', $app->getInput()->getCmd('update_signature', ''));
        $this->setState('download.key', $app->getInput()->getCmd('download_key', ''));

        ViewAccess::applyPublicationState($this);
    }

    /**
     * Method to get version data.
     *
     * @param   integer  $pk  The id of the version.
     *
     * @throws  \Exception
     *
     * @return  object|\Exception  Version object on success, false or exception on failure.
     *
     * @since  1.0.0
     */
    public function getVersion($pk = null)
    {
        $pk = (!empty($pk)) ? $pk : (int) $this->getState('version.id');

        if (empty($pk)) {
            $pk = $this->getVersionID();
        }

        if ($this->_version === null) {
            $this->_version = [];
        }

        if (!isset($this->_version[$pk])) {
            try {
                $db    = $this->getDatabase();
                $query = $db->getQuery(true)
                    ->select(['v.*', 'p.id as project_id', 'p.element', 'p.download_type', 'p.visible', 'p.update_server'])
                    ->from($db->quoteName('#__swjprojects_versions', 'v'))
                    ->leftJoin($db->quoteName('#__swjprojects_projects', 'p') . ' ON p.id = v.project_id')
                    ->leftJoin($db->quoteName('#__swjprojects_categories', 'c') . ' ON c.id = p.catid')
                    ->where('v.id =' . (int) $pk);

                // Filter by published state
                ViewAccess::restrictCategory($db, $query, 'c');
                ViewAccess::restrict($db, $query, ['p.access', 'v.access']);
                $published = $this->getState('filter.published');
                if (is_numeric($published)) {
                    $query->where('v.state = ' . (int) $published)
                        ->where('p.state = ' . (int) $published)
                        ->where('c.state = ' . (int) $published);
                } elseif (is_array($published)) {
                    $published = ArrayHelper::toInteger($published);
                    $published = implode(',', $published);

                    $query->where('v.state IN (' . $published . ')')
                        ->where('p.state IN (' . $published . ')')
                        ->where('c.state IN (' . $published . ')');
                }

                $data = $db->setQuery($query)->loadObject();

                if (!$data || (!$data->visible && !$this->isUpdateDownload($data))) {
                    throw new ResourceNotFound(Text::_('COM_SWJPROJECTS_ERROR_VERSION_NOT_FOUND'), 404);
                }

                $data->filename = $data->element . '_' . VersionHelper::number($data);

                $this->_version[$pk] = $data;
            } catch (\Exception $e) {
                throw new \Exception(Text::_($e->getMessage()), $e->getCode());
            }
        }

        return $this->_version[$pk];
    }

    private function isUpdateDownload(object $version): bool
    {
        return $version->update_server && UpdateDownload::matches(
            (int) $version->project_id,
            (int) $version->id,
            (string) $this->getState('download.signature')
        );
    }

    /**
     * Method to get version id from project.
     *
     * @param   integer  $pk  The id of the project.
     *
     * @throws  \Exception
     *
     * @return  integer|\Exception  Version id on success, exception on failure.
     *
     * @since  1.0.0
     */
    public function getVersionID($pk = null)
    {
        $pk = (!empty($pk)) ? $pk : (int) $this->getState('project.id');

        if (empty($pk)) {
            $pk = $this->getProjectID();
        }

        if ($this->_versionID === null) {
            $this->_versionID = [];
        }

        $cacheKey = $pk . ':' . (int) VersionResolver::allowUnstableLatestDownloads();

        if (!isset($this->_versionID[$cacheKey])) {
            try {
                $db    = $this->getDatabase();
                $query = $db->getQuery(true)
                    ->select('v.id')
                    ->from($db->quoteName('#__swjprojects_versions', 'v'))
                    ->leftJoin($db->quoteName('#__swjprojects_projects', 'p') . ' ON p.id = v.project_id')
                    ->leftJoin($db->quoteName('#__swjprojects_categories', 'c') . ' ON c.id = p.catid')
                    ->where('p.visible = 1')
                    ->where('p.id =' . (int) $pk);

                // Filter by published state
                ViewAccess::restrictCategory($db, $query, 'c');
                ViewAccess::restrict($db, $query, ['p.access', 'v.access']);
                $published = $this->getState('filter.published');
                if (is_numeric($published)) {
                    $query->where('v.state = ' . (int) $published)
                        ->where('p.state = ' . (int) $published)
                        ->where('c.state = ' . (int) $published);
                } elseif (is_array($published)) {
                    $published = ArrayHelper::toInteger($published);
                    $published = implode(',', $published);

                    $query->where('v.state IN (' . $published . ')')
                        ->where('p.state IN (' . $published . ')')
                        ->where('c.state IN (' . $published . ')');
                }

                VersionResolver::applyLatestVersionSelection($query, $db, 'v');

                $data = VersionResolver::firstAvailable($db, $query)?->id;

                if (!$data) {
                    throw new ResourceNotFound(Text::_('COM_SWJPROJECTS_ERROR_VERSION_NOT_FOUND'), 404);
                }

                $this->_versionID[$cacheKey] = $data;
            } catch (\Exception $e) {
                throw new \Exception(Text::_($e->getMessage()), $e->getCode());
            }
        }

        return $this->_versionID[$cacheKey];
    }

    /**
     * Method to get project id from element.
     *
     * @param   string  $pk  The id of the project.
     *
     * @throws  \Exception
     *
     * @return  integer|\Exception  Project id on success, exception on failure.
     *
     * @since  1.0.0
     */
    public function getProjectID($pk = null)
    {
        $pk = (!empty($pk)) ? $pk : $this->getState('project.element');

        if (!empty($this->getState('project.id'))) {
            return $this->getState('project.id');
        }

        if ($this->_projectID === null) {
            $this->_projectID = [];
        }

        if (empty($pk)) {
            throw new ResourceNotFound(Text::_('COM_SWJPROJECTS_ERROR_PROJECT_NOT_FOUND'), 404);
        }

        if (!isset($this->_projectID[$pk])) {
            try {
                $db    = $this->getDatabase();
                $query = $db->getQuery(true)
                    ->select('p.id')
                    ->from($db->quoteName('#__swjprojects_projects', 'p'))
                    ->leftJoin($db->quoteName('#__swjprojects_categories', 'c') . ' ON c.id = p.catid')
                    ->where('p.visible = 1')
                    ->where($db->quoteName('p.element') . ' = ' . $db->quote($pk));

                // Filter by published state
                ViewAccess::restrictCategory($db, $query, 'c');
                ViewAccess::restrict($db, $query, ['p.access']);
                $published = $this->getState('filter.published');
                if (is_numeric($published)) {
                    $query->where('p.state = ' . (int) $published)
                        ->where('c.state = ' . (int) $published);
                } elseif (is_array($published)) {
                    $published = ArrayHelper::toInteger($published);
                    $published = implode(',', $published);

                    $query->where('p.state IN (' . $published . ')')
                        ->where('c.state IN (' . $published . ')');
                }

                $data = $db->setQuery($query)->loadResult();

                if (empty($data)) {
                    throw new ResourceNotFound(Text::_('COM_SWJPROJECTS_ERROR_PROJECT_NOT_FOUND'), 404);
                }

                $this->_projectID[$pk] = $data;
            } catch (\Exception $e) {
                throw new \Exception(Text::_($e->getMessage()), $e->getCode());
            }
        }

        return $this->_projectID[$pk];
    }

    /**
     * Method to get file.
     *
     * @throws  \Exception
     *
     * @return  object|\Exception  Download file object on success, false or exception on failure.
     *
     * @since  1.0.0
     */
    public function getFile()
    {
        $version = $this->getVersion();
        $this->getDownloadKeyId($version);

        $path = VersionArchive::find((int) $version->id);
        if ($path === null) {
            throw new ResourceNotFound(Text::_('COM_SWJPROJECTS_ERROR_FILE_NOT_FOUND'), 404);
        }

        // Prepare return object
        $file       = new \stdClass();
        $file->name = $version->filename . '.' . File::getExt($path);
        $file->path = $path;
        $file->type = mime_content_type($file->path);

        return $file;
    }

    /** Only a paid download with a database licence can consume a quota. */
    private function getDownloadKeyId(object $version): ?int
    {
        if ($version->download_type === 'free') {
            return null;
        }

        $key = KeysHelper::checkKey((int) $version->project_id, $this->getState('download.key'));
        if (!$key) {
            throw new \Exception(Text::_('COM_SWJPROJECTS_ERROR_INVALID_KEY'), 403);
        }

        // The configured master key returns true, never a row ID.
        return $key === true ? null : $key;
    }

    /**
     * Admit a fully read file before sending any bytes. One InnoDB statement
     * updates both counters or neither, even when two requests saw the last slot.
     *
     * @throws  \Exception
     *
     * @since  1.0.0
     */
    public function setDownload()
    {
        $version   = $this->getVersion();
        $projectId = (int) $version->project_id;
        $keyId     = $this->getDownloadKeyId($version);

        /** @var DatabaseDriver $db */
        $db    = $this->getDatabase();
        $query = $db->createQuery()
            ->update($db->quoteName('#__swjprojects_versions', 'v'))
            ->join('INNER', $db->quoteName('#__swjprojects_projects', 'p'), 'p.id = v.project_id')
            ->set('v.downloads = v.downloads + 1')
            ->where('v.id = :versionId')
            ->where('v.project_id = :projectId')
            ->where($version->visible ? 'p.visible = 1' : 'p.update_server = 1')
            ->where('p.download_type = :downloadType')
            ->bind(':versionId', $version->id, ParameterType::INTEGER)
            ->bind(':projectId', $projectId, ParameterType::INTEGER)
            ->bind(':downloadType', $version->download_type);

        if ($keyId !== null) {
            $key = $this->getState('download.key');
            $query->join('INNER', $db->quoteName('#__swjprojects_keys', 'k'), 'k.id = :keyId')
                ->where($db->quoteName('k.key') . ' = :downloadKey')
                ->set('k.limit_count = k.limit_count - ' . $db->quoteName('k.limit'))
                ->bind(':keyId', $keyId, ParameterType::INTEGER)
                ->bind(':downloadKey', $key);
            KeysHelper::restrictActiveKeys($db, $query, $projectId);
        }

        $db->setQuery($query)->execute();
        if (!$db->getAffectedRows()) {
            if ($keyId !== null) {
                throw new \Exception(Text::_('COM_SWJPROJECTS_ERROR_INVALID_KEY'), 403);
            }

            throw new ResourceNotFound(Text::_('COM_SWJPROJECTS_ERROR_VERSION_NOT_FOUND'), 404);
        }
    }
}
