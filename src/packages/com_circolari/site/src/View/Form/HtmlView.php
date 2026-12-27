<?php

/**
 * @package    Com_Circolari
 * @author     Eddy Prosperi <eddy.prosperi@protocollicreativi.it>
 * @copyright  2025 Eddy Prosperi
 * @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
 * SPDX-License-Identifier: GPL-2.0-or-later
 */

namespace Pcrt\Component\Circolari\Site\View\Form;

\defined('_JEXEC') or die;

use Joomla\CMS\Factory;
use Joomla\CMS\Language\Text;
use Joomla\CMS\MVC\View\HtmlView as BaseHtmlView;
use Joomla\CMS\Router\Route;
use Joomla\CMS\Uri\Uri;

/**
 * Il modulo per inserire o modificare una circolare dal sito.
 */
class HtmlView extends BaseHtmlView
{
    /**
     * @var \Joomla\CMS\Form\Form
     */
    protected $form;

    /**
     * La circolare com'e' salvata ora (vuota se si sta inserendo).
     *
     * @var object
     */
    protected $item;

    /**
     * Gli allegati salvati: si mostrano quelli, non cio' che e' rimasto in sospeso dopo un
     * invio respinto.
     *
     * @var array<int, array{id: int, path: string, title: string, ordering: int}>
     */
    protected $allegati = [];

    /**
     * Per ogni tipo di firma, i testi dei pulsanti.
     *
     * @var array<int, string[]>
     */
    protected $pulsantiPerTipo = [];

    /**
     * @var \Joomla\Registry\Registry
     */
    protected $params;

    public function display($tpl = null): void
    {
        $app    = Factory::getApplication();
        $utente = $this->getCurrentUser();

        // Chi non ha fatto l'accesso va alla pagina di accesso, e poi torna qui.
        if ($utente->guest) {
            $app->enqueueMessage(Text::_('JGLOBAL_YOU_MUST_LOGIN_FIRST'), 'warning');
            $app->redirect(
                Route::_('index.php?option=com_users&view=login&return=' . base64_encode(Uri::getInstance()->toString()), false)
            );

            return;
        }

        // Etichette e messaggi del modulo stanno nella lingua dell'amministrazione.
        $app->getLanguage()->load('com_circolari', JPATH_ADMINISTRATOR . '/components/com_circolari');

        /** @var \Pcrt\Component\Circolari\Site\Model\FormModel $modello */
        $modello = $this->getModel();

        $this->params = $modello->getState()->get('params');
        $this->item   = $modello->getItem();

        $id = (int) ($this->item->id ?? 0);

        // Lo stesso controllo del salvataggio: aprire il modulo non deve essere piu' facile
        // che inviarlo.
        $permesso = $id === 0
            ? $utente->authorise('core.create', 'com_circolari')
            : ($utente->authorise('core.edit', 'com_circolari')
                || ($utente->authorise('core.edit.own', 'com_circolari') && (int) $this->item->created_by === (int) $utente->id));

        if (!$permesso) {
            throw new \Exception(Text::_('JERROR_ALERTNOAUTHOR'), 403);
        }

        $this->form            = $modello->getForm();
        $this->allegati        = (array) ($this->item->attachments ?? []);
        $this->pulsantiPerTipo = $modello->getPulsantiPerTipo();

        $this->setDocumentTitle(Text::_($id === 0 ? 'COM_CIRCOLARI_MODULO_TITOLO_NUOVA' : 'COM_CIRCOLARI_MODULO_TITOLO_MODIFICA'));
        $this->getDocument()->setMetaData('robots', 'noindex, nofollow');

        parent::display($tpl);
    }
}
