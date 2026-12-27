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
use Pcrt\Component\Circolari\Administrator\Helper\AvvisiHelper;
use Pcrt\Component\Circolari\Administrator\Model\AvvisiModel;

/** @var \Pcrt\Component\Circolari\Administrator\View\Avvisi\HtmlView $this */

$wa = $this->getDocument()->getWebAssetManager();
$wa->useScript('table.columns')
    ->useScript('multiselect');

$listOrder = $this->escape($this->state->get('list.ordering'));
$listDirn  = $this->escape($this->state->get('list.direction'));
$canEdit   = $this->getCurrentUser()->authorise('core.edit', 'com_circolari');
?>
<form action="<?php echo Route::_('index.php?option=com_circolari&view=avvisi'); ?>" method="post" name="adminForm" id="adminForm">
    <div class="row">
        <div class="col-md-12">
            <div id="j-main-container" class="j-main-container">
                <?php foreach ($this->fermo as $problema) : ?>
                    <div class="alert alert-warning">
                        <span class="icon-exclamation-triangle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('WARNING'); ?></span>
                        <?php echo Text::_($problema); ?>
                    </div>
                <?php endforeach; ?>

                <?php echo LayoutHelper::render('joomla.searchtools.default', ['view' => $this]); ?>
                <?php if (empty($this->items)) : ?>
                    <div class="alert alert-info">
                        <span class="icon-info-circle" aria-hidden="true"></span><span class="visually-hidden"><?php echo Text::_('INFO'); ?></span>
                        <?php echo Text::_($this->activeFilters ? 'JGLOBAL_NO_MATCHING_RESULTS' : 'COM_CIRCOLARI_AVVISI_NESSUNO'); ?>
                    </div>
                <?php else : ?>
                    <table class="table" id="avvisiList">
                        <caption class="visually-hidden">
                            <?php echo Text::_('COM_CIRCOLARI_TITOLO_AVVISI'); ?>,
                            <span id="orderedBy"><?php echo Text::_('JGLOBAL_SORTED_BY'); ?> </span>,
                            <span id="filteredBy"><?php echo Text::_('JGLOBAL_FILTERED_BY'); ?></span>
                        </caption>
                        <thead>
                            <tr>
                                <td class="w-1 text-center">
                                    <?php echo HTMLHelper::_('grid.checkall'); ?>
                                </td>
                                <th scope="col">
                                    <?php echo HTMLHelper::_('searchtools.sort', 'COM_CIRCOLARI_REPORT_CIRCOLARE', 'c.title', $listDirn, $listOrder); ?>
                                </th>
                                <th scope="col" class="w-20">
                                    <?php echo Text::_('JSTATUS'); ?>
                                </th>
                                <th scope="col" class="w-5 text-end">
                                    <?php echo Text::_('COM_CIRCOLARI_AVVISI_DESTINATARI'); ?>
                                </th>
                                <th scope="col" class="w-5 text-end">
                                    <?php echo Text::_('COM_CIRCOLARI_AVVISI_INVIATI'); ?>
                                </th>
                                <th scope="col" class="w-5 text-end">
                                    <?php echo Text::_('COM_CIRCOLARI_AVVISI_IN_ATTESA'); ?>
                                </th>
                                <th scope="col" class="w-5 text-end">
                                    <?php echo Text::_('COM_CIRCOLARI_AVVISI_NON_RIUSCITI'); ?>
                                </th>
                                <th scope="col" class="w-5 text-end">
                                    <?php echo Text::_('COM_CIRCOLARI_AVVISI_ANNULLATI'); ?>
                                </th>
                                <th scope="col" class="w-3 d-none d-md-table-cell">
                                    <?php echo Text::_('JGRID_HEADING_ID'); ?>
                                </th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->items as $i => $item) :
                                $titolo       = (string) ($item->circolare_title ?? '');
                                $nonRaggiunti = $this->nonRaggiunti[(int) $item->id] ?? [];
                                $errore       = AvvisiHelper::motivo((string) $item->ultimo_errore);
                                $nota         = AvvisiHelper::motivo((string) $item->nota);
                                ?>
                                <tr class="row<?php echo $i % 2; ?>">
                                    <td class="text-center">
                                        <?php echo HTMLHelper::_('grid.id', $i, $item->id, false, 'cid', 'cb', $titolo); ?>
                                    </td>
                                    <th scope="row">
                                        <?php if ($canEdit) : ?>
                                            <a href="<?php echo Route::_('index.php?option=com_circolari&task=circolare.edit&id=' . (int) $item->circolare_id); ?>" title="<?php echo Text::_('JACTION_EDIT'); ?> <?php echo $this->escape($titolo); ?>">
                                                <?php echo $this->escape($titolo); ?></a>
                                        <?php else : ?>
                                            <?php echo $this->escape($titolo); ?>
                                        <?php endif; ?>
                                        <?php // «text-break» e non «break-word»: nell'amministrazione di Joomla la seconda spezza le
                                        // parole ovunque (serve agli alias), la prima solo quelle che non stanno in una riga. ?>
                                        <div class="small fw-normal text-break">
                                            <?php echo Text::sprintf('COM_CIRCOLARI_AVVISI_OGGETTO', $this->escape((string) $item->oggetto)); ?>
                                        </div>
                                        <div class="small fw-normal">
                                            <?php $quando = HTMLHelper::_('date', $item->richiesto, Text::_('DATE_FORMAT_LC5')); ?>
                                            <?php if (!empty($item->richiedente)) : ?>
                                                <?php echo Text::sprintf('COM_CIRCOLARI_AVVISI_CHIESTO_IL_DA', $quando, $this->escape((string) $item->richiedente)); ?>
                                            <?php else : ?>
                                                <?php echo Text::sprintf('COM_CIRCOLARI_AVVISI_CHIESTO_IL', $quando); ?>
                                            <?php endif; ?>
                                        </div>
                                    </th>
                                    <td class="small">
                                        <span class="badge <?php echo AvvisiHelper::colore($item->stato); ?>"><?php echo AvvisiHelper::nome($item->stato); ?></span>
                                        <?php if ($errore !== '' && ((int) $item->in_attesa > 0 || (int) $item->falliti > 0)) : ?>
                                            <div class="text-break"><?php echo Text::sprintf('COM_CIRCOLARI_AVVISI_ULTIMO_ERRORE', $this->escape($errore)); ?></div>
                                        <?php endif; ?>
                                        <?php if ($nota !== '' && (int) $item->annullati > 0) : ?>
                                            <div><?php echo Text::sprintf('COM_CIRCOLARI_AVVISI_MOTIVO_ANNULLATI', $this->escape($nota)); ?></div>
                                        <?php endif; ?>
                                        <?php if ($nonRaggiunti) : ?>
                                            <details class="mt-1">
                                                <summary><?php echo Text::_('COM_CIRCOLARI_AVVISI_NON_RAGGIUNTI'); ?></summary>
                                                <ul class="list-unstyled mb-0">
                                                    <?php foreach (array_slice($nonRaggiunti, 0, AvvisiModel::NON_RAGGIUNTI_IN_ELENCO) as $destinatario) : ?>
                                                        <li>
                                                            <?php if ((int) $destinatario->user_id === 0) : ?>
                                                                <?php echo Text::sprintf('COM_CIRCOLARI_AVVISI_LISTA', $this->escape((string) $destinatario->indirizzo)); ?>
                                                            <?php elseif ((string) $destinatario->nome === '') : ?>
                                                                <?php echo Text::_('COM_CIRCOLARI_AVVISI_UTENTE_ELIMINATO'); ?>
                                                            <?php else : ?>
                                                                <?php echo $this->escape((string) $destinatario->nome); ?>
                                                            <?php endif; ?>
                                                            <span class="text-muted">(<?php echo $this->escape(AvvisiHelper::motivo((string) $destinatario->errore)); ?>)</span>
                                                        </li>
                                                    <?php endforeach; ?>
                                                    <?php if (count($nonRaggiunti) > AvvisiModel::NON_RAGGIUNTI_IN_ELENCO) : ?>
                                                        <li><?php echo Text::sprintf('COM_CIRCOLARI_AVVISI_NON_RAGGIUNTI_ALTRI', (int) $item->falliti - AvvisiModel::NON_RAGGIUNTI_IN_ELENCO); ?></li>
                                                    <?php endif; ?>
                                                </ul>
                                            </details>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end"><?php echo (int) $item->destinatari; ?></td>
                                    <td class="text-end"><?php echo (int) $item->inviati; ?></td>
                                    <td class="text-end"><?php echo (int) $item->in_attesa; ?></td>
                                    <td class="text-end"><?php echo (int) $item->falliti; ?></td>
                                    <td class="text-end"><?php echo (int) $item->annullati; ?></td>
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
