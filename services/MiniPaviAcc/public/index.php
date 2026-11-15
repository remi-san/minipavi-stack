<?php
/**
 * ACCUEIL MINIPAVI
 * @file index.php
 * @author Jean-arthur SILVE <ludojoey@astroz.com>
 * @version 1.0 Novembre 2023
 *
 * Licence GNU GPL v2 ou superieure
 *
 * minipavi-stack: la logique du service est dans src/Service.php
 */

// minipavi-stack: seul ce dossier public/ est servi par Apache, le reste est dans le dossier parent
require __DIR__.'/../vendor/autoload.php';

error_reporting(E_ERROR);
ini_set('display_errors',0);

(new MiniPaviService\Service(
	dirname(__DIR__).'/config/services.xml',	// liste des services
	dirname(__DIR__).'/config/pages',		// pages: accueil (index.xml), annuaire (directory.xml)
))->run();
