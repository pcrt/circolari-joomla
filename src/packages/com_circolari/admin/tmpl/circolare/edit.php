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

/** @var \Pcrt\Component\Circolari\Administrator\View\Circolare\HtmlView $this */

$wa = $this->getDocument()->getWebAssetManager();
$wa->useScript('keepalive')
    ->useScript('form.validate');
?>
<form action="<?php echo Route::_('index.php?option=com_circolari&layout=edit&id=' . (int) $this->item->id); ?>" method="post" name="adminForm" id="circolare-form" aria-label="<?php echo Text::_((int) $this->item->id === 0 ? 'COM_CIRCOLARI_TITOLO_CIRCOLARE_NUOVA' : 'COM_CIRCOLARI_TITOLO_CIRCOLARE_MODIFICA', true); ?>" class="form-validate">

    <?php echo LayoutHelper::render('joomla.edit.title_alias', $this); ?>

    <div class="main-card">
        <?php echo HTMLHelper::_('uitab.startTabSet', 'myTab', ['active' => 'details', 'recall' => true, 'breakpoint' => 768]); ?>

        <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'details', Text::_('COM_CIRCOLARI_TAB_CIRCOLARE')); ?>
        <div class="row">
            <div class="col-lg-9">
                <?php
                echo $this->form->renderField('description');
                echo $this->form->renderField('image');
                echo $this->form->renderField('attachments');
                ?>
            </div>
            <div class="col-lg-3">
                <?php
                echo $this->form->renderField('state');
                echo $this->form->renderField('catid');
                ?>
            </div>
        </div>
        <?php echo HTMLHelper::_('uitab.endTab'); ?>

        <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'firma', Text::_('COM_CIRCOLARI_FIELDSET_FIRMA')); ?>
        <div class="row">
            <div class="col-12 col-lg-8">
                <fieldset id="fieldset-firma" class="options-form">
                    <legend><?php echo Text::_('COM_CIRCOLARI_FIELDSET_FIRMA'); ?></legend>
                    <div>
                        <?php echo $this->form->renderFieldset('firma'); ?>
                    </div>
                </fieldset>
            </div>
        </div>
        <?php echo HTMLHelper::_('uitab.endTab'); ?>

        <?php echo HTMLHelper::_('uitab.addTab', 'myTab', 'publishing', Text::_('JGLOBAL_FIELDSET_PUBLISHING')); ?>
        <div class="row">
            <div class="col-12 col-lg-6">
                <fieldset id="fieldset-publishing" class="options-form">
                    <legend><?php echo Text::_('JGLOBAL_FIELDSET_PUBLISHING'); ?></legend>
                    <div>
                        <?php
                        foreach (['publish_up', 'publish_down', 'created', 'created_by', 'modified', 'modified_by', 'hits', 'id'] as $campo) {
                            echo $this->form->renderField($campo);
                        }
                        ?>
                    </div>
                </fieldset>
            </div>
        </div>
        <?php echo HTMLHelper::_('uitab.endTab'); ?>

        <?php echo HTMLHelper::_('uitab.endTabSet'); ?>
    </div>

    <input type="hidden" name="task" value="">
    <?php echo HTMLHelper::_('form.token'); ?>
</form>
