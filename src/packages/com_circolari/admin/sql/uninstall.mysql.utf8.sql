--
-- Circolari Online: la disinstallazione toglie le otto tabelle del componente.
--
-- @copyright  2025 Eddy Prosperi
-- @license    GNU General Public License versione 2 o successiva; vedi LICENSE.txt
--
-- Le categorie le toglie Joomla da solo. I file caricati (allegati e copertine) restano
-- nella cartella images/ del sito: sono documenti della scuola, non del componente.
--

DROP TABLE IF EXISTS `#__circolari_avvisi_coda`;
DROP TABLE IF EXISTS `#__circolari_avvisi`;
DROP TABLE IF EXISTS `#__circolari_usergroups`;
DROP TABLE IF EXISTS `#__circolari_firme`;
DROP TABLE IF EXISTS `#__circolari_firmetipi_bottoni`;
DROP TABLE IF EXISTS `#__circolari_firmetipi`;
DROP TABLE IF EXISTS `#__circolari_attachments`;
DROP TABLE IF EXISTS `#__circolari`;
