<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Layout\LayoutHelper;
use Joomla\CMS\Router\Route;

/** @var \Pcrt\Component\Circolari\Administrator\View\Reportfirme\HtmlView $this */

$wa = $this->getDocument()->getWebAssetManager();
$wa->useScript('table.columns');

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn  = $this->escape($this->state->get('list.direction'));
?>
<form action="<?php echo Route::_('index.php?option=com_circolari&view=reportfirme'); ?>" method="post" name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
                <?php if (empty($this->items)) : ?>
                    <div class="alert alert-info">
                        <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                        <?php echo Text::_('JGLOBAL_NO_MATCHING_RESULTS'); ?>
                    </div>
                <?php else : ?>
                    <table class="table" id="reportfirmeList">
                        <caption class="visually-hidden">
                            <?php echo Text::_('COM_CIRCOLARI_TITOLO_REPORTFIRME'); ?>,
                            <span id="orderedBy"><?php echo Text::_('JGLOBAL_SORTED_BY'); ?> </span>,
                            <span id="filteredBy"><?php echo Text::_('JGLOBAL_FILTERED_BY'); ?></span>
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">
                                    <?php echo HTMLHelper::_('searchtools.sort', 'COM_CIRCOLARI_REPORT_CIRCOLARE', 'c.title', $listDirn, $listOrder); ?>
                                </th>
                                <th scope="col" class="w-20">
                                    <?php echo HTMLHelper::_('searchtools.sort', 'COM_CIRCOLARI_REPORT_NOME', 'u.name', $listDirn, $listOrder); ?>
                                </th>
                                <th scope="col" class="w-20 d-none d-lg-table-cell">
                                    <?php echo Text::_('COM_CIRCOLARI_REPORT_EMAIL'); ?>
                                </th>
                                <th scope="col" class="w-15">
                                    <?php echo Text::_('COM_CIRCOLARI_REPORT_SCELTA'); ?>
                                </th>
                                <th scope="col" class="w-15">
                                    <?php echo HTMLHelper::_('searchtools.sort', 'COM_CIRCOLARI_REPORT_DATA_FIRMA', 'f.data_firma', $listDirn, $listOrder); ?>
                                </th>
                                <th scope="col" class="w-3 d-none d-md-table-cell">
                                    <?php echo HTMLHelper::_('searchtools.sort', 'JGRID_HEADING_ID', 'f.id', $listDirn, $listOrder); ?>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->items as $i => $item) : ?>
                                <tr class="row<?php echo $i % 2; ?>">
                                    <th scope="row">
                                        <?php echo $this->escape($item->circolare_title); ?>
                                    </th>
                                    <td>
                                        <?php echo $this->escape($item->user_name); ?>
                                        <div class="small"><?php echo $this->escape($item->username); ?></div>
                                    </td>
                                    <td class="small d-none d-lg-table-cell">
                                        <?php echo $this->escape($item->email); ?>
                                    </td>
                                    <td>
                                        <?php echo $this->escape((string) ($item->scelta_label ?? '')); ?>
                                    </td>
                                    <td class="small">
                                        <?php echo HTMLHelper::_('date', $item->data_firma, Text::_('DATE_FORMAT_LC5')); ?>
                                    </td>
                                    <td class="d-none d-md-table-cell">
                                        <?php echo (int) $item->id; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>

                    <?php echo $this->pagination->getListFooter(); ?>
                <?php endif; ?>

                <input type="hidden" name="task" value="">
                <input type="hidden" name="boxchecked" value="0">
                <?php echo HTMLHelper::_('form.token'); ?>
            </div>
        </div>
    </div>
</form>
