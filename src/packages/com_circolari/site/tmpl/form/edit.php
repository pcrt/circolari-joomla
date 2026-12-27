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
use Pcrt\Component\Circolari\Administrator\Helper\OpzioniHelper;
use Pcrt\Component\Circolari\Site\Helper\FileHelper;

/** @var \Pcrt\Component\Circolari\Site\View\Form\HtmlView $this */

$id = (int) ($this->item->id ?? 0);

// Tipi di file e peso massimo li decide il server al salvataggio (Caricamenti), leggendo le
// Opzioni del componente. Qui servono per avvisare subito chi compila e per far proporre al
// telefono i file giusti.
$copertine    = OpzioniHelper::ESTENSIONI_COPERTINA;
$allegati     = OpzioniHelper::estensioniAllegati();
$pesoMassimo  = OpzioniHelper::dimensioneMassima();
$invioMassimo = OpzioniHelper::invioMassimo();
$pesoAiuto    = $pesoMassimo > 0 ? ' ' . Text::sprintf('COM_CIRCOLARI_MODULO_PESO_MASSIMO', FileHelper::pesoLeggibile($pesoMassimo)) : '';

$wa = $this->getDocument()->getWebAssetManager();
$wa->useScript('keepalive')
    ->useScript('form.validate')
    ->useScript('com_circolari.modulo')
    ->useStyle('com_circolari.sito');

Text::script('COM_CIRCOLARI_MODULO_TIPO_NON_AMMESSO');
Text::script('COM_CIRCOLARI_MODULO_FILE_TROPPO_GRANDE');
Text::script('COM_CIRCOLARI_MODULO_INVIO_TROPPO_GRANDE');

$copertina = FileHelper::immagine((string) ($this->item->image ?? ''), Text::_('COM_CIRCOLARI_MODULO_COPERTINA_ATTUALE'), 'com-circolari-modulo__anteprima');
$prossimo  = 0;
?>
<div class="com-circolari-modulo<?php echo $this->classi; ?>">
    <h1><?php echo Text::_($id === 0 ? 'COM_CIRCOLARI_MODULO_TITOLO_NUOVA' : 'COM_CIRCOLARI_MODULO_TITOLO_MODIFICA'); ?></h1>

    <form action="<?php echo Route::_('index.php?option=com_circolari&view=form&layout=edit&id=' . $id); ?>" method="post" name="adminForm" id="adminForm" class="form-validate" enctype="multipart/form-data">

        <fieldset class="com-circolari-modulo__sezione">
            <legend><?php echo Text::_('COM_CIRCOLARI_MODULO_SEZIONE_CIRCOLARE'); ?></legend>
            <?php
            echo $this->form->renderField('title');
            echo $this->form->renderField('alias');
            echo $this->form->renderField('catid');
            echo $this->form->renderField('state');
            echo $this->form->renderField('description');
            ?>
        </fieldset>

        <fieldset class="com-circolari-modulo__sezione"
            data-peso-massimo="<?php echo (int) $pesoMassimo; ?>"
            data-peso-leggibile="<?php echo $this->escape(FileHelper::pesoLeggibile($pesoMassimo)); ?>"
            data-invio-massimo="<?php echo (int) $invioMassimo; ?>"
            data-invio-leggibile="<?php echo $this->escape(FileHelper::pesoLeggibile($invioMassimo)); ?>">
            <legend><?php echo Text::_('COM_CIRCOLARI_MODULO_SEZIONE_FILE'); ?></legend>

            <div class="mb-4">
                <label class="form-label" for="com-circolari-copertina"><?php echo Text::_('COM_CIRCOLARI_MODULO_COPERTINA'); ?></label>
                <?php if ($copertina !== '') : ?>
                    <div class="d-flex align-items-center gap-3 mb-2">
                        <?php echo $copertina; ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="com-circolari-copertina-togli" name="copertina_togli" value="1">
                            <label class="form-check-label" for="com-circolari-copertina-togli"><?php echo Text::_('COM_CIRCOLARI_MODULO_COPERTINA_TOGLI'); ?></label>
                        </div>
                    </div>
                <?php endif; ?>
                <input type="file" class="form-control" id="com-circolari-copertina" name="copertina"
                    accept="<?php echo $this->escape('.' . implode(',.', $copertine)); ?>"
                    data-estensioni="<?php echo $this->escape(implode(',', $copertine)); ?>"
                    aria-describedby="com-circolari-copertina-aiuto">
                <div class="form-text" id="com-circolari-copertina-aiuto">
                    <?php echo Text::sprintf('COM_CIRCOLARI_MODULO_COPERTINA_AIUTO', $this->escape(implode(', ', $copertine))) . $this->escape($pesoAiuto); ?>
                </div>
            </div>

            <div class="com-circolari-modulo__allegati" id="com-circolari-allegati">
                <p class="form-label mb-1"><?php echo Text::_('COM_CIRCOLARI_MODULO_ALLEGATI'); ?></p>
                <p class="form-text mt-0">
                    <?php echo Text::sprintf('COM_CIRCOLARI_MODULO_ALLEGATI_AIUTO', $this->escape(implode(', ', $allegati))) . $this->escape($pesoAiuto); ?>
                </p>

                <div class="com-circolari-modulo__righe" data-righe>
                    <?php foreach ($this->allegati as $allegato) : ?>
                        <?php
                        $indice = $prossimo++;
                        $nome   = 'allegati[' . $indice . ']';
                        $campo  = 'com-circolari-allegato-' . $indice;
                        ?>
                        <fieldset class="com-circolari-modulo__riga border rounded p-3 mb-3">
                            <legend class="h6">
                                <?php echo Text::_('COM_CIRCOLARI_MODULO_ALLEGATO_ATTUALE'); ?>:
                                <?php echo $this->escape(basename((string) $allegato['path'])); ?>
                            </legend>
                            <input type="hidden" name="<?php echo $nome; ?>[id]" value="<?php echo (int) $allegato['id']; ?>">
                            <div class="row g-3 align-items-end">
                                <div class="col-md-5">
                                    <label class="form-label" for="<?php echo $campo; ?>-titolo"><?php echo Text::_('COM_CIRCOLARI_MODULO_ALLEGATO_TITOLO'); ?></label>
                                    <input type="text" class="form-control" id="<?php echo $campo; ?>-titolo" name="<?php echo $nome; ?>[titolo]" maxlength="255" value="<?php echo $this->escape((string) $allegato['title']); ?>">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label" for="<?php echo $campo; ?>-ordine"><?php echo Text::_('COM_CIRCOLARI_MODULO_ALLEGATO_ORDINE'); ?></label>
                                    <input type="number" class="form-control" id="<?php echo $campo; ?>-ordine" name="<?php echo $nome; ?>[ordine]" min="0" value="<?php echo $indice + 1; ?>">
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label" for="<?php echo $campo; ?>-file"><?php echo Text::_('COM_CIRCOLARI_MODULO_ALLEGATO_SOSTITUISCI'); ?></label>
                                    <input type="file" class="form-control" id="<?php echo $campo; ?>-file" name="<?php echo $nome; ?>[file]"
                                        accept="<?php echo $this->escape('.' . implode(',.', $allegati)); ?>"
                                        data-estensioni="<?php echo $this->escape(implode(',', $allegati)); ?>">
                                </div>
                            </div>
                            <div class="form-check mt-3">
                                <input class="form-check-input" type="checkbox" id="<?php echo $campo; ?>-togli" name="<?php echo $nome; ?>[togli]" value="1">
                                <label class="form-check-label" for="<?php echo $campo; ?>-togli"><?php echo Text::_('COM_CIRCOLARI_MODULO_ALLEGATO_TOGLI'); ?></label>
                            </div>
                        </fieldset>
                    <?php endforeach; ?>
                </div>

                <button type="button" class="btn btn-outline-primary" data-aggiungi data-prossimo="<?php echo $prossimo; ?>">
                    <?php echo Text::_('COM_CIRCOLARI_MODULO_ALLEGATO_AGGIUNGI'); ?>
                </button>

                <?php // La riga di un allegato nuovo: lo script la copia, mettendo il numero al posto di __N__. ?>
                <template data-modello>
                    <fieldset class="com-circolari-modulo__riga border rounded p-3 mb-3">
                        <legend class="h6"><?php echo Text::_('COM_CIRCOLARI_MODULO_ALLEGATO_NUOVO'); ?></legend>
                        <div class="row g-3 align-items-end">
                            <div class="col-md-5">
                                <label class="form-label" for="com-circolari-allegato-__N__-file"><?php echo Text::_('COM_CIRCOLARI_MODULO_ALLEGATO_FILE'); ?></label>
                                <input type="file" class="form-control" id="com-circolari-allegato-__N__-file" name="allegati[__N__][file]"
                                    accept="<?php echo $this->escape('.' . implode(',.', $allegati)); ?>"
                                    data-estensioni="<?php echo $this->escape(implode(',', $allegati)); ?>">
                            </div>
                            <div class="col-md-5">
                                <label class="form-label" for="com-circolari-allegato-__N__-titolo"><?php echo Text::_('COM_CIRCOLARI_MODULO_ALLEGATO_TITOLO'); ?></label>
                                <input type="text" class="form-control" id="com-circolari-allegato-__N__-titolo" name="allegati[__N__][titolo]" maxlength="255">
                            </div>
                            <div class="col-md-2">
                                <label class="form-label" for="com-circolari-allegato-__N__-ordine"><?php echo Text::_('COM_CIRCOLARI_MODULO_ALLEGATO_ORDINE'); ?></label>
                                <input type="number" class="form-control" id="com-circolari-allegato-__N__-ordine" name="allegati[__N__][ordine]" min="0" value="__P__">
                            </div>
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-danger mt-3" data-togli-riga>
                            <?php echo Text::_('COM_CIRCOLARI_MODULO_ALLEGATO_TOGLI'); ?>
                        </button>
                    </fieldset>
                </template>
            </div>
        </fieldset>

        <fieldset class="com-circolari-modulo__sezione" data-pulsanti="<?php echo $this->escape(json_encode($this->pulsantiPerTipo, JSON_UNESCAPED_UNICODE)); ?>">
            <legend><?php echo Text::_('COM_CIRCOLARI_FIELDSET_FIRMA'); ?></legend>
            <?php echo $this->form->renderFieldset('firma'); ?>
            <p class="com-circolari-modulo__anteprima-pulsanti" data-anteprima hidden>
                <span><?php echo Text::_('COM_CIRCOLARI_MODULO_ANTEPRIMA_PULSANTI'); ?></span>
                <span data-anteprima-elenco></span>
            </p>
        </fieldset>

        <div class="com-circolari-modulo__azioni d-flex gap-2 mt-4">
            <button type="submit" class="btn btn-primary" name="task" value="circolare.save">
                <?php echo Text::_('JSAVE'); ?>
            </button>
            <button type="submit" class="btn btn-secondary" name="task" value="circolare.cancel" formnovalidate>
                <?php echo Text::_('JCANCEL'); ?>
            </button>
        </div>

        <?php echo HTMLHelper::_('form.token'); ?>
    </form>
</div>
