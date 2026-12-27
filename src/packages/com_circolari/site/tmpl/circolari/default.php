<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;
use Joomla\CMS\Router\Route;
use Pcrt\Component\Circolari\Site\Helper\RouteHelper;

/** @var \Pcrt\Component\Circolari\Site\View\Circolari\HtmlView $this */

$adesso       = Factory::getDate()->toSql();
$mostraData   = (bool) $this->params->get('show_date', 1);
$mostraVisite = (bool) $this->params->get('show_hits', 0);
$descrizione  = $this->categoria && $this->params->get('show_description', 1) ? trim((string) $this->categoria->description) : '';

$this->getDocument()->getWebAssetManager()->useStyle('com_circolari.sito');
?>
<div class="com-circolari-elenco<?php echo $this->classi; ?>">
    <?php if ($this->titolo !== '') : ?>
        <h1><?php echo $this->escape($this->titolo); ?></h1>
    <?php endif; ?>

    <?php if ($descrizione !== '') : ?>
        <div class="com-circolari-elenco__descrizione">
            <?php echo HTMLHelper::_('content.prepare', $descrizione, '', 'com_circolari.category'); ?>
        </div>
    <?php endif; ?>

    <?php if ($this->puoInserire) : ?>
        <p class="com-circolari-elenco__azioni">
            <a class="btn btn-primary" href="<?php echo Route::_(RouteHelper::modulo()); ?>">
                <?php echo Text::_('COM_CIRCOLARI_ELENCO_NUOVA'); ?>
            </a>
        </p>
    <?php endif; ?>

    <?php if (!$this->items) : ?>
        <div class="alert alert-info">
            <?php echo Text::_('COM_CIRCOLARI_ELENCO_VUOTO'); ?>
        </div>
    <?php else : ?>
        <table class="table table-striped com-circolari-elenco__tabella">
            <caption class="visually-hidden"><?php echo Text::_('COM_CIRCOLARI_ELENCO_DIDASCALIA'); ?></caption>
            <thead>
                <tr>
                    <th scope="col"><?php echo Text::_('COM_CIRCOLARI_ELENCO_COLONNA_TITOLO'); ?></th>
                    <?php if ($mostraData) : ?>
                        <th scope="col"><?php echo Text::_('COM_CIRCOLARI_ELENCO_COLONNA_DATA'); ?></th>
                    <?php endif; ?>
                    <?php if ($mostraVisite) : ?>
                        <th scope="col" class="text-end"><?php echo Text::_('COM_CIRCOLARI_ELENCO_COLONNA_VISITE'); ?></th>
                    <?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($this->items as $circolare) : ?>
                    <?php
                    $link        = Route::_(RouteHelper::circolare((int) $circolare->id, (int) $circolare->catid, (string) $circolare->alias));
                    $programmata = !empty($circolare->publish_up) && $circolare->publish_up > $adesso;
                    $scaduta     = !empty($circolare->publish_down) && $circolare->publish_down < $adesso;
                    ?>
                    <tr>
                        <th scope="row">
                            <a href="<?php echo $link; ?>"><?php echo $this->escape($circolare->title); ?></a>
                            <?php if ((int) $circolare->firma_obbligatoria === 1 && !empty($circolare->scadenza)) : ?>
                                <?php if ($circolare->scadenza >= $adesso) : ?>
                                    <span class="badge text-bg-warning">
                                        <?php echo Text::sprintf('COM_CIRCOLARI_ETICHETTA_FIRMA', HTMLHelper::_('date', $circolare->scadenza, Text::_('DATE_FORMAT_LC4'))); ?>
                                    </span>
                                <?php else : ?>
                                    <span class="badge text-bg-secondary"><?php echo Text::_('COM_CIRCOLARI_ETICHETTA_FIRMA_CHIUSA'); ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                            <?php if ($programmata) : ?>
                                <span class="badge text-bg-secondary"><?php echo Text::_('COM_CIRCOLARI_ETICHETTA_PROGRAMMATA'); ?></span>
                            <?php elseif ($scaduta) : ?>
                                <span class="badge text-bg-secondary"><?php echo Text::_('COM_CIRCOLARI_ETICHETTA_SCADUTA'); ?></span>
                            <?php endif; ?>
                        </th>
                        <?php if ($mostraData) : ?>
                            <td>
                                <time datetime="<?php echo HTMLHelper::_('date', $circolare->pubblicata, 'c'); ?>">
                                    <?php echo HTMLHelper::_('date', $circolare->pubblicata, Text::_('DATE_FORMAT_LC4')); ?>
                                </time>
                            </td>
                        <?php endif; ?>
                        <?php if ($mostraVisite) : ?>
                            <td class="text-end"><?php echo (int) $circolare->hits; ?></td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>

        <?php if ($this->pagination->pagesTotal > 1) : ?>
            <nav class="com-circolari-elenco__pagine" aria-label="<?php echo Text::_('JLIB_HTML_PAGINATION'); ?>">
                <?php echo $this->pagination->getPagesLinks(); ?>
                <p class="counter"><?php echo $this->pagination->getPagesCounter(); ?></p>
            </nav>
        <?php endif; ?>
    <?php endif; ?>
</div>
