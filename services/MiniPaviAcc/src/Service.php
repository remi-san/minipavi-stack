<?php
/**
 * ACCUEIL MINIPAVI
 * @author Jean-arthur SILVE <ludojoey@astroz.com>
 * @version 1.0 Novembre 2023
 *
 * Licence GNU GPL v2 ou superieure
 *
 * minipavi-stack: logique du index.php de MiniPaviAcc (MiniPavi 1.6.1), déplacée dans une classe.
 * Pages décrites dans config/pages/ (index.xml: accueil, directory.xml: annuaire), liste des
 * services par config/services.xml.
 */

namespace MiniPaviService;

use MiniPavi\MiniPaviCli;
use MiniPaviService\Controller\IndexController;
use MiniPaviService\Directory\ServiceList;
use MiniPaviService\Directory\Parser\{ServicesXmlParser, ServicesXmlException};
use MiniPaviService\Page;
use MiniPaviService\Page\Parser\{PageXmlParser, PageXmlException};
use MiniPaviService\Page\Template\TemplateException;

final class Service {

	// Nombre de services par page de l'annuaire
	private const SERVICES_PER_PAGE = 4;

	/*****************
	*** servicesFile: liste des services (config/services.xml)
	*** pagesDir: dossier des pages (config/pages/), avec index.xml (accueil) et directory.xml (annuaire)
	******************/

	public function __construct(
		private string $servicesFile,
		private string $pagesDir,
	) {
	}

	/*****************
	*** Répond à une requête : de la passerelle MiniPavi, ou d'un navigateur
	******************/

	public function run(): void {
		if (strpos(@$_SERVER['HTTP_USER_AGENT'],'MiniPAVI') === false) {
			$this->redirectBrowser();
			return;
		}

		// minipavi-stack: ServicesXmlParser au lieu de getConfig(), et erreur visible dans les logs
		// du conteneur et sur le Minitel (trigger_error produit une notice, masquée par error_reporting(E_ERROR))
		try {
			$services = (new ServicesXmlParser())->parseFile($this->servicesFile);
		} catch (ServicesXmlException $e) {
			$this->configError($this->servicesFile,$e->getMessage());
			return;
		}
		// minipavi-stack: pages d'accueil et d'annuaire décrites dans config/pages/, chacune avec
		// obligatoirement un <input> pour la saisie du code du service. Les modèles reçoivent leurs
		// données et sont affichés une fois ici, pour vérifier qu'ils conviennent
		$file = $this->pagesDir.'/index.xml';
		try {
			$welcomePage = $this->loadPage($file);
			$welcomePage->display($this->welcomeData($services));
			$file = $this->pagesDir.'/directory.xml';
			$directoryPage = $this->loadPage($file);
			$directoryPage->display($this->directoryData($services,0));
		} catch (PageXmlException|TemplateException $e) {
			$this->configError($file,$e->getMessage());
			return;
		}

		try {
			$this->answer($services,$welcomePage,$directoryPage);
		} catch (\Exception $e) {
			throw new \Exception('Erreur MiniPavi '.$e->getMessage());
		}
	}

	/*****************
	*** minipavi-stack: ouvert dans un navigateur (et non par la passerelle), redirige vers l'émulateur
	*** local qui charge ce service via la passerelle locale, au lieu de ceux de minipavi.fr choisis par
	*** MiniPaviCli::start(). La passerelle joint ce conteneur sous le nom SERVICES_INTERNAL_HOST.
	******************/

	private function redirectBrowser(): void {
		$serviceUrl = 'http://'.(getenv('SERVICES_INTERNAL_HOST') ?: 'services').$_SERVER['REQUEST_URI'];
		$gw = rtrim(getenv('GATEWAY_URL') ?: 'ws://localhost:8182/','/').'/?url='.urlencode($serviceUrl);
		header('Location: '.(getenv('EMULATOR_URL') ?: 'http://localhost:8081/').'index.php?gw='.urlencode($gw));
	}

	/*****************
	*** Page d'un fichier XML, qui doit avoir un <input> pour la saisie du code du service
	******************/

	private function loadPage(string $file): Page {
		$page = (new PageXmlParser())->parseFile($file);
		if ($page->readInput() === null)
			throw new PageXmlException(basename($file).': the page needs an <input> for the service code');
		return $page;
	}

	/*****************
	*** Données de la page d'accueil : {{services}}, {{serviceCount}}
	******************/

	private function welcomeData(ServiceList $services): array {
		return array('services'=>$services,'serviceCount'=>count($services));
	}

	/*****************
	*** Données de l'annuaire montrant la page pageIndex (à partir de 0) de la liste des services :
	*** {{services}} (ceux de cette page), {{serviceCount}}, {{page}} et {{pageCount}}
	******************/

	private function directoryData(ServiceList $services, int $pageIndex): array {
		return array(
			'services'=>array_slice(iterator_to_array($services),$pageIndex*self::SERVICES_PER_PAGE,self::SERVICES_PER_PAGE),
			'serviceCount'=>count($services),
			'page'=>$pageIndex+1,
			'pageCount'=>max(1,(int)ceil(count($services)/self::SERVICES_PER_PAGE)),
		);
	}

	/*****************
	*** minipavi-stack: fichier de configuration absent ou invalide. Écrit la raison dans les
	*** logs du conteneur (stderr), et affiche une erreur sur le Minitel au lieu d'un écran vide
	*** reason: message de la PageXmlException ou ServicesXmlException
	******************/

	private function configError(string $configFile, string $reason): void {
		error_log("[MiniPaviAcc] invalid configuration: $reason");

		MiniPaviCli::start();
		if (MiniPaviCli::$fctn == 'FIN')
			return;
		$vdt = MiniPaviCli::clearScreen().VDT_CUROFF;
		$vdt.= MiniPaviCli::writeCentered(10,"Service d'accueil indisponible",VDT_TXTRED);
		$vdt.= MiniPaviCli::writeCentered(12,"Erreur dans ".basename($configFile),VDT_TXTWHITE);
		$vdt.= MiniPaviCli::writeCentered(13,"(voir les logs du conteneur)",VDT_TXTWHITE);
		$vdt.= MiniPaviCli::writeCentered(16,"Corrigez puis tapez Répétition",VDT_TXTYELLOW);
		$self = 'http://'.$_SERVER['HTTP_HOST'].$_SERVER['PHP_SELF'];
		// La touche suivante recharge index.php à l'étape d'accueil : avec un contexte vide,
		// aucune étape ne correspondrait et la boucle principale tournerait indéfiniment
		MiniPaviCli::send($vdt,$self,serialize(array('step'=>'home')),true,null,false);
	}

	/*****************
	*** Traite la saisie de l'utilisateur selon l'étape où il se trouve (accueil ou annuaire),
	*** et envoie à la passerelle la réponse : contenu, commande de saisie et page suivante
	******************/

	private function answer(ServiceList $services, Page $welcomePage, Page $directoryPage): void {
		MiniPaviCli::start();

		if (MiniPaviCli::$fctn == 'CNX' || MiniPaviCli::$fctn == 'DIRECTCNX') {
			// Initialisation du contexte utilisateur
			$context = array();
			$context['step']='home';
			MiniPaviCli::$content=array();
			trigger_error("[MiniPaviAcc] CNX");
		} else {
			$context = unserialize(MiniPaviCli::$context);		// Récupération du contexte utilisateur
		}

		if (MiniPaviCli::$fctn == 'FIN') {
				// Deconnexion
				trigger_error("[MiniPaviAcc] DECO");
				return;
		}


		$indexController = new IndexController($welcomePage, new Directory($services), $context['controller_state'] ?? Controller::STATE_INIT);

		$vdt='';		// Contenu à envoyer au Minitel de l'utilisateur
		$cmd=null;		// Commande à executer au niveau de MiniPAVI
		$goUrl = false;
		$directCall=false;
		$response = null;

		while(true) {
			switch ($context['step']) {
				case 'home':
					$response = $indexController->run();
					$context['controller_state'] = $indexController->state();
					$vdt = $response->getVdt()??$vdt;
					$context = $response->execute($context, $vdt);

					if ($response->interrupts()) {
						return;
					}
					break;
				case 'directory':
				case 'annuaire/init':	// Annuaire des services
					$context['page'] = 0;

				case 'annuaire': // 101
				case 'annuaire/afficheliste': //102
					// minipavi-stack: annuaire décrit par config/pages/directory.xml, affiché en entier à chaque page
					$vdt = PRO_MIN.PRO_LOCALECHO_OFF.$directoryPage->display($this->directoryData($services,(int)$context['page']));

				case 'annuaire/initsaisie': //108:
					// minipavi-stack: champ et touches de validation décrits par <input> dans config/pages/directory.xml
					$cmd=$directoryPage->readInput();
					$context['step'] = 'annuaire/traitesaisie';
					break 2;

				case 'annuaire/traitesaisie': //110:
					if (MiniPaviCli::$fctn == 'REPETITION') {
						$context['step'] = 'annuaire';
						break;
					}
					if (MiniPaviCli::$fctn == 'SOMMAIRE') {
						$context['step'] = 'home';
						break;
					}

					if ( MiniPaviCli::$fctn == 'SUITE') {
						$page = (int)$context['page'];
						if ((self::SERVICES_PER_PAGE*($page+1)) < count($services)) {
							$context['page']++;
							$context['step'] = 'annuaire/afficheliste';
							break;
						}
						$vdt=MiniPaviCli::writeLine0('Dernière page');
						$context['step'] = 'annuaire/initsaisie';
						break;
					}
					if ( MiniPaviCli::$fctn == 'RETOUR') {
						$page = (int)$context['page'];
						if ($page>0) {
							$context['page']--;
							$context['step'] = 'annuaire/afficheliste';
							break;
						}
						$vdt=MiniPaviCli::writeLine0('Première page');
						$context['step'] = 'annuaire/initsaisie';
						break;
					}

					if (MiniPaviCli::$fctn == 'ENVOI') {
						$code = trim(MiniPaviCli::$content[0]);
						$url = $services->find($code)?->url ?? false;
						if ($url === false) {
							$vdt=MiniPaviCli::writeLine0("Service inexistant");
							$context['step'] = 'annuaire/initsaisie';
							break;
						}
						$vdt=MiniPaviCli::writeLine0("Cnx en cours. Cnx/Fin pour revenir.");
						$directCall='yes-cnx';
						$goUrl = true;
						break 2;
					}
					break 2;
			}
		}

		// Url à appeller lors de la prochaine saisie utilisateur (ou sans attendre si directCall=true)

		if (!$goUrl)
			$nextPage=$this->protocol()."://".$_SERVER['HTTP_HOST']."".$_SERVER['PHP_SELF'];
		else
			$nextPage=$url;

		MiniPaviCli::send($vdt,$nextPage,serialize($context),true,$cmd,$directCall);
	}

	/*****************
	*** Protocole (http ou https) sous lequel ce service a été appelé
	******************/

	private function protocol(): string {
		if (!empty($_SERVER['HTTPS']) && strtolower($_SERVER['HTTPS']) !== 'off')
			return 'https';
		if (isset($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower($_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https')
			return 'https';
		if (!empty($_SERVER['HTTP_FRONT_END_HTTPS']) && strtolower($_SERVER['HTTP_FRONT_END_HTTPS']) !== 'off')
			return 'https';
		if (isset($_SERVER['SERVER_PORT']) && intval($_SERVER['SERVER_PORT']) === 443)
			return 'https';
		return 'http';
	}
}
