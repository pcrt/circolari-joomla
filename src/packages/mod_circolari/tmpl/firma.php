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
 * Layout «Elenco con stato della firma»: accanto a ogni circolare dice se l'utente l'ha
 * firmata, se deve ancora farlo ed entro quando.
 *
 * Si firma nella pagina della circolare, dove si legge il testo: qui c'e' solo lo stato.
 *
 * @var \Joomla\CMS\Application\CMSApplicationInterface  $app
 * @var \Joomla\Registry\Registry                        $params
 * @var object[]                                         $circolari
 * @var array{testo: string, link: string}|null          $pulsante
 */

$app->getDocument()->getWebAssetManager()->registerAndUseStyle('mod_circolari', 'mod_circolari/mod_circolari.css');

$descrizione = trim((string) $params->get('descrizione', ''));
$mostraData  = (int) $params->get('show_date', 1) === 1;
?>
<div class="mod-circolari mod-circolari--firma">
    <?php if ($descrizione !== '') : ?>
        <p class="mod-circolari__descrizione"><?php echo nl2br(htmlspecialchars($descrizione, ENT_QUOTES, 'UTF-8')); ?></p>
    <?php endif; ?>

    <?php if (!$circolari) : ?>
        <p class="mod-circolari__vuoto"><?php echo Text::_('MOD_CIRCOLARI_VUOTO'); ?></p>
    <?php else : ?>
        <ul class="mod-circolari__elenco">
            <?php foreach ($circolari as $circolare) : ?>
                <li class="mod-circolari__voce">
                    <a class="mod-circolari__titolo" href="<?php echo $circolare->link; ?>">
                        <?php echo htmlspecialchars((string) $circolare->title, ENT_QUOTES, 'UTF-8'); ?>
                    </a>
                    <?php if ($mostraData) : ?>
                        <time class="mod-circolari__data" datetime="<?php echo HTMLHelper::_('date', $circolare->pubblicata, 'c'); ?>">
                            <?php echo HTMLHelper::_('date', $circolare->pubblicata, Text::_('DATE_FORMAT_LC4')); ?>
                        </time>
                    <?php endif; ?>
                    <?php if ($circolare->firma) : ?>
                        <span class="mod-circolari__stato badge text-bg-success">
                            <?php echo Text::sprintf('MOD_CIRCOLARI_FIRMATA', htmlspecialchars((string) $circolare->firma->scelta_label, ENT_QUOTES, 'UTF-8')); ?>
                        </span>
                    <?php elseif ($circolare->da_firmare && !$circolare->firma_aperta) : ?>
                        <span class="mod-circolari__stato badge text-bg-secondary">
                            <?php echo Text::_('MOD_CIRCOLARI_TERMINE_SCADUTO'); ?>
                        </span>
                    <?php elseif ($circolare->da_firmare && !empty($circolare->scadenza)) : ?>
                        <span class="mod-circolari__stato badge text-bg-warning">
                            <?php echo Text::sprintf('MOD_CIRCOLARI_DA_FIRMARE_ENTRO', HTMLHelper::_('date', $circolare->scadenza, Text::_('DATE_FORMAT_LC4'))); ?>
                        </span>
                    <?php elseif ($circolare->da_firmare) : ?>
                        <span class="mod-circolari__stato badge text-bg-warning">
                            <?php echo Text::_('MOD_CIRCOLARI_DA_FIRMARE'); ?>
                        </span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($pulsante) : ?>
        <p class="mod-circolari__azioni">
            <a class="btn btn-outline-primary btn-sm" href="<?php echo htmlspecialchars($pulsante['link'], ENT_QUOTES, 'UTF-8'); ?>">
                <?php echo htmlspecialchars($pulsante['testo'], ENT_QUOTES, 'UTF-8'); ?>
            </a>
        </p>
    <?php endif; ?>
</div>
