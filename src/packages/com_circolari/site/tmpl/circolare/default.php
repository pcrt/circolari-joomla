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
use Joomla\CMS\Router\Route;
use Joomla\CMS\Session\Session;
use Joomla\CMS\Uri\Uri;
use Pcrt\Component\Circolari\Administrator\Helper\AvvisiHelper;
use Pcrt\Component\Circolari\Site\Helper\FileHelper;
use Pcrt\Component\Circolari\Site\Helper\RouteHelper;

/** @var \Pcrt\Component\Circolari\Site\View\Circolare\HtmlView $this */

$circolare  = $this->item;
$id         = (int) $circolare->id;
$pubblicata = $circolare->publish_up ?: $circolare->created;
$copertina  = FileHelper::immagine((string) $circolare->image, '', 'img-fluid');
$allegati   = FileHelper::allegati($this->allegati);

$this->getDocument()->getWebAssetManager()->useStyle('com_circolari.sito');
?>
<article class="com-circolari-circolare<?php echo $this->classi; ?>">
    <?php if (empty($circolare->pubblica)) : ?>
        <div class="alert alert-warning">
            <?php echo Text::_('COM_CIRCOLARI_NON_PUBBLICA'); ?>
        </div>
    <?php endif; ?>

    <header class="com-circolari-circolare__testata">
        <h1><?php echo $this->escape($circolare->title); ?></h1>
        <p class="com-circolari-circolare__data">
            <time datetime="<?php echo HTMLHelper::_('date', $pubblicata, 'c'); ?>">
                <?php echo Text::sprintf('COM_CIRCOLARI_PUBBLICATA_IL', HTMLHelper::_('date', $pubblicata, Text::_('DATE_FORMAT_LC3'))); ?>
            </time>
        </p>
        <?php if ($this->puoModificare) : ?>
            <p class="com-circolari-circolare__azioni">
                <a class="btn btn-secondary btn-sm" href="<?php echo Route::_(RouteHelper::modulo($id)); ?>">
                    <?php echo Text::_('COM_CIRCOLARI_MODIFICA'); ?>
                </a>
            </p>
        <?php endif; ?>
    </header>

    <?php if ($copertina !== '') : ?>
        <figure class="com-circolari-circolare__immagine">
            <?php echo $copertina; ?>
        </figure>
    <?php endif; ?>

    <?php if ($this->firmaRichiesta) : ?>
        <section class="com-circolari-firma card mb-4" aria-labelledby="com-circolari-firma-titolo">
            <div class="card-body">
                <h2 class="h5 card-title" id="com-circolari-firma-titolo"><?php echo Text::_('COM_CIRCOLARI_FIRMA_TITOLO'); ?></h2>

                <?php if (!empty($circolare->scadenza)) : ?>
                    <p>
                        <?php echo Text::sprintf($this->firmaAperta ? 'COM_CIRCOLARI_FIRMA_ENTRO' : 'COM_CIRCOLARI_FIRMA_CHIUSA', HTMLHelper::_('date', $circolare->scadenza, Text::_('DATE_FORMAT_LC2'))); ?>
                    </p>
                <?php endif; ?>

                <?php if ($this->firma) : ?>
                    <p class="alert alert-success mb-0">
                        <?php echo Text::sprintf('COM_CIRCOLARI_FIRMA_FATTA', HTMLHelper::_('date', $this->firma->data_firma, Text::_('DATE_FORMAT_LC2')), $this->escape((string) $this->firma->scelta_label)); ?>
                    </p>
                <?php elseif ($this->ospite) : ?>
                    <p class="mb-0">
                        <?php echo Text::_('COM_CIRCOLARI_FIRMA_ACCEDI_TESTO'); ?>
                        <a href="<?php echo $this->escape(RouteHelper::accesso(Uri::getInstance()->toString())); ?>">
                            <?php echo Text::_('COM_CIRCOLARI_FIRMA_ACCEDI_LINK'); ?>
                        </a>
                    </p>
                <?php elseif ($this->puoFirmare && $this->firmaAperta && $this->pulsanti) : ?>
                    <form action="<?php echo Route::_('index.php?option=com_circolari&task=circolare.firma'); ?>" method="post" class="com-circolari-firma__modulo">
                        <p><?php echo Text::_('COM_CIRCOLARI_FIRMA_SCEGLI'); ?></p>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach ($this->pulsanti as $pulsante) : ?>
                                <button type="submit" name="pulsante" value="<?php echo (int) $pulsante->id; ?>" class="btn btn-primary">
                                    <?php echo $this->escape($pulsante->label); ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                        <input type="hidden" name="id" value="<?php echo $id; ?>">
                        <?php echo HTMLHelper::_('form.token'); ?>
                    </form>
                <?php elseif (!$this->puoFirmare) : ?>
                    <p class="mb-0"><?php echo Text::_('COM_CIRCOLARI_FIRMA_NON_DESTINATARIO'); ?></p>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <div class="com-circolari-circolare__testo">
        <?php echo HTMLHelper::_('content.prepare', (string) $circolare->description, '', 'com_circolari.circolare'); ?>
    </div>

    <?php if ($allegati) : ?>
        <section class="com-circolari-allegati mt-4" aria-labelledby="com-circolari-allegati-titolo">
            <h2 class="h5" id="com-circolari-allegati-titolo"><?php echo Text::_('COM_CIRCOLARI_ALLEGATI'); ?></h2>
            <ul class="com-circolari-allegati__elenco list-unstyled">
                <?php foreach ($allegati as $allegato) : ?>
                    <?php $dettagli = implode(', ', array_filter([$allegato['tipo'], $allegato['peso']])); ?>
                    <li class="com-circolari-allegati__voce">
                        <a href="<?php echo $this->escape($allegato['indirizzo']); ?>">
                            <?php echo $this->escape($allegato['titolo']); ?>
                        </a>
                        <?php if ($dettagli !== '') : ?>
                            <span class="text-muted small">(<?php echo $this->escape($dettagli); ?>)</span>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>
    <?php endif; ?>

    <?php if ($this->avviso) : ?>
        <?php
        $avviso       = $this->avviso;
        $statoAvviso  = AvvisiHelper::stato($avviso);
        $erroreAvviso = AvvisiHelper::motivo((string) $avviso->ultimo_errore);
        $notaAvviso   = AvvisiHelper::motivo((string) $avviso->nota);
        ?>
        <section class="com-circolari-avviso card mt-4" aria-labelledby="com-circolari-avviso-titolo">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h5 mb-0" id="com-circolari-avviso-titolo"><?php echo Text::_('COM_CIRCOLARI_AVVISO_ULTIMO_TITOLO'); ?></h2>
                <span class="badge <?php echo AvvisiHelper::colore($statoAvviso); ?>"><?php echo AvvisiHelper::nome($statoAvviso); ?></span>
            </div>
            <div class="card-body">
                <p>
                    <?php echo Text::sprintf(
                        'COM_CIRCOLARI_AVVISO_ULTIMO_CONTI',
                        HTMLHelper::_('date', $avviso->richiesto, Text::_('DATE_FORMAT_LC2')),
                        (int) $avviso->destinatari,
                        (int) $avviso->inviati,
                        (int) $avviso->in_attesa,
                        (int) $avviso->falliti,
                        (int) $avviso->annullati
                    ); ?>
                </p>
                <?php if ((int) $avviso->in_attesa > 0) : ?>
                    <p><?php echo Text::_('COM_CIRCOLARI_AVVISO_IN_CORSO_TESTO'); ?></p>
                <?php endif; ?>
                <?php if ($erroreAvviso !== '' && ((int) $avviso->in_attesa > 0 || (int) $avviso->falliti > 0)) : ?>
                    <p><?php echo Text::sprintf('COM_CIRCOLARI_AVVISI_ULTIMO_ERRORE', $this->escape($erroreAvviso)); ?></p>
                <?php endif; ?>
                <?php if ($notaAvviso !== '' && (int) $avviso->annullati > 0) : ?>
                    <p><?php echo Text::sprintf('COM_CIRCOLARI_AVVISI_MOTIVO_ANNULLATI', $this->escape($notaAvviso)); ?></p>
                <?php endif; ?>
                <?php if ((int) $avviso->falliti > 0) : ?>
                    <form action="<?php echo Route::_('index.php?option=com_circolari&task=circolare.riprovaAvvisi'); ?>" method="post" class="com-circolari-avviso__modulo">
                        <button type="submit" class="btn btn-secondary btn-sm"><?php echo Text::_('COM_CIRCOLARI_AVVISI_RIPROVA'); ?></button>
                        <input type="hidden" name="id" value="<?php echo $id; ?>">
                        <?php echo HTMLHelper::_('form.token'); ?>
                    </form>
                <?php endif; ?>
            </div>
        </section>
    <?php endif; ?>

    <?php if ($this->puoVedereFirme && $this->firmaRichiesta) : ?>
        <section class="com-circolari-firme card mt-4" aria-labelledby="com-circolari-firme-titolo">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h5 mb-0" id="com-circolari-firme-titolo">
                    <?php echo Text::_('COM_CIRCOLARI_FIRME_TITOLO'); ?>
                    <span class="badge text-bg-secondary"><?php echo count($this->firme); ?></span>
                </h2>
                <?php if ($this->firme) : ?>
                    <?php // Pulsante pieno: quello con il solo bordo, sul fondo grigio dell'intestazione,
                    // con Cassiopeia non arriva al contrasto di 4,5 a 1. ?>
                    <a class="btn btn-secondary btn-sm" href="<?php echo Route::_('index.php?option=com_circolari&task=circolare.esportaFirme&id=' . $id . '&' . Session::getFormToken() . '=1'); ?>">
                        <?php echo Text::_('COM_CIRCOLARI_FIRME_SCARICA'); ?>
                    </a>
                <?php endif; ?>
            </div>
            <?php if (!$this->firme) : ?>
                <div class="card-body">
                    <p class="mb-0"><?php echo Text::_('COM_CIRCOLARI_FIRME_NESSUNA'); ?></p>
                </div>
            <?php else : ?>
                <div class="table-responsive">
                    <table class="table table-sm mb-0">
                        <thead>
                            <tr>
                                <th scope="col"><?php echo Text::_('COM_CIRCOLARI_FIRME_COLONNA_NOME'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_CIRCOLARI_FIRME_COLONNA_UTENTE'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_CIRCOLARI_FIRME_COLONNA_SCELTA'); ?></th>
                                <th scope="col"><?php echo Text::_('COM_CIRCOLARI_FIRME_COLONNA_DATA'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($this->firme as $riga) : ?>
                                <tr>
                                    <th scope="row"><?php echo $this->escape((string) $riga->user_name); ?></th>
                                    <td><?php echo $this->escape((string) $riga->username); ?></td>
                                    <td><?php echo $this->escape((string) $riga->scelta_label); ?></td>
                                    <td><?php echo HTMLHelper::_('date', $riga->data_firma, Text::_('DATE_FORMAT_LC5')); ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    <?php endif; ?>
</article>
