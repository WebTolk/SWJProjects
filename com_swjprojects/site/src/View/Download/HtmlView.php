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

namespace Joomla\Component\SWJProjects\Site\View\Download;

defined('_JEXEC') or die;

use Joomla\CMS\Application\SiteApplication;
use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\Controller\Exception\ResourceNotFound;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\Component\SWJProjects\Site\Model\DownloadModel;

use function defined;
use function implode;
use function ob_end_clean;

class HtmlView extends BaseHtmlView
{
    /**
     * File path.
     *
     * @var  object
     *
     * @since  1.2.0
     */
    protected $file;

    /**
     * Display the view.
     *
     * @param   string  $tpl  The name of the template file to parse.
     *
     * @throws  \Exception
     *
     * @since  1.2.0
     */
    public function display($tpl = null)
    {
        /** @var DownloadModel $model */
        $model      = $this->getModel();
        $this->file = $model->getFile();

        // Check for errors
        if ($errors = $model->getErrors()) {
            throw new \Exception(implode('\n', $errors), 500);
        }

        // Verify the whole file before debiting. php://temp spills large downloads to disk.
        $source = @fopen($this->file->path, 'rb');
        if (!$source) {
            throw new ResourceNotFound(Text::_('COM_SWJPROJECTS_ERROR_FILE_NOT_FOUND'), 404);
        }

        $stream = fopen('php://temp/maxmemory:2097152', 'w+b');
        try {
            $size = fstat($source)['size'] ?? 0;
            if (!$stream || $size < 1 || stream_copy_to_stream($source, $stream) !== $size || !rewind($stream)) {
                throw new ResourceNotFound(Text::_('COM_SWJPROJECTS_ERROR_FILE_NOT_FOUND'), 404);
            }

            // A failed admission must still be able to return an ordinary error response.
            $model->setDownload();
            /** @var SiteApplication $app */
            $app = Factory::getApplication();
            while (ob_get_level() > 0 && @ob_end_clean()) {
                // Remove nested output buffers before streaming.
            }

            $app->clearHeaders();
            $app->setHeader('Cache-Control', 'private, no-store', true);
            $app->setHeader('Content-Type', $this->file->type, true);
            $app->setHeader('Content-Disposition', 'attachment; filename=' . $this->file->name . ';', true);
            $app->sendHeaders();

            fpassthru($stream);
        } finally {
            fclose($source);
            if ($stream) {
                fclose($stream);
            }
        }

        // Close application
        $app->close();
    }
}
