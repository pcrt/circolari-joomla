<?php

/**
 * @package    Mod_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

defined('_JEXEC') or die;

use Joomla\CMS\HTML\HTMLHelper;
use Joomla\CMS\Language\Text;

/**
 * Layout «Scorrimento orizzontale»: una fila di riquadri che si scorre con il dito, con la
 * rotella o con la tastiera.
 *
 * Lo scorrimento e' del browser (CSS scroll-snap): nessuno script, nessuna libreria da
 * caricare, e funziona anche con la tastiera e con i lettori di schermo.
 *
 * @var \stdClass                                        $module
 * @var \Joomla\CMS\Application\CMSApplicationInterface  $app
 * @var \Joomla\Registry\Registry                        $params
 * @var object[]                                         $circolari
 * @var array{testo: string, link: string}|null          $pulsante
 */

$app->getDocument()->getWebAssetManager()->registerAndUseStyle('mod_circolari', 'mod_circolari/mod_circolari.css');

$descrizione = trim((string) $params->get('descrizione', ''));
$mostraData  = (int) $params->get('show_date', 1) === 1;
?>
<div class="mod-circolari mod-circolari--scorrimento">
    <?php if ($descrizione !== '') : ?>
        <p class="mod-circolari__descrizione"><?php echo nl2br(htmlspecialchars($descrizione, ENT_QUOTES, 'UTF-8')); ?></p>
    <?php endif; ?>

    <?php if (!$circolari) : ?>
        <p class="mod-circolari__vuoto"><?php echo Text::_('MOD_CIRCOLARI_VUOTO'); ?></p>
    <?php else : ?>
        <?php // tabindex: la fila deve potersi scorrere anche con le frecce della tastiera. ?>
        <div class="mod-circolari__scorrimento" role="region" tabindex="0" aria-label="<?php echo htmlspecialchars((string) $module->title, ENT_QUOTES, 'UTF-8'); ?>">
            <ul class="mod-circolari__riquadri">
                <?php foreach ($circolari as $circolare) : ?>
                    <li class="mod-circolari__riquadro card">
                        <div class="card-body">
                            <p class="mod-circolari__meta">
                                <span class="mod-circolari__categoria"><?php echo htmlspecialchars((string) $circolare->category_title, ENT_QUOTES, 'UTF-8'); ?></span>
                                <?php if ($mostraData) : ?>
                                    <time class="mod-circolari__data" datetime="<?php echo HTMLHelper::_('date', $circolare->pubblicata, 'c'); ?>">
                                        <?php echo HTMLHelper::_('date', $circolare->pubblicata, Text::_('DATE_FORMAT_LC4')); ?>
                                    </time>
                                <?php endif; ?>
                            </p>
                            <p class="mod-circolari__titolo-riquadro">
                                <a class="mod-circolari__titolo stretched-link" href="<?php echo $circolare->link; ?>">
                                    <?php echo htmlspecialchars((string) $circolare->title, ENT_QUOTES, 'UTF-8'); ?>
                                </a>
                            </p>
                            <?php if ($circolare->da_firmare && !empty($circolare->scadenza) && $circolare->firma_aperta && !$circolare->firma) : ?>
                                <p class="mod-circolari__stato badge text-bg-warning">
                                    <?php echo Text::sprintf('MOD_CIRCOLARI_DA_FIRMARE_ENTRO', HTMLHelper::_('date', $circolare->scadenza, Text::_('DATE_FORMAT_LC4'))); ?>
                                </p>
                            <?php endif; ?>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <?php if ($pulsante) : ?>
        <p class="mod-circolari__azioni">
            <a class="btn btn-outline-primary btn-sm" href="<?php echo htmlspecialchars($pulsante['link'], ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo htmlspecialchars($pulsante['testo'], ENT_QUOTES, 'UTF-8'); ?>
            </a>
        </p>
    <?php endif; ?>
</div>
