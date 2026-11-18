<?php

declare(strict_types=1);

namespace MiniPaviAcc\Tests;

use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Core\Router;
use MiniPaviService\Core\ContextSerializer;
use MiniPaviService\Core\Service;
use MiniPaviService\Minitel\Terminal;
use MiniPaviService\Message\Messages;
use MiniPaviService\Testing\ServiceTester;
use MiniPaviService\Minitel\Keyboard;
use MiniPaviService\Minitel\LocalEcho;
use MiniPaviService\Minitel\Scroll;
use PHPUnit\Framework\TestCase;

/**
 * Sessions of a user on MiniPaviAcc, as served (config/container.php)
 */
final class MiniPaviAccTest extends TestCase
{
    private ServiceTester $tester;

    protected function setUp(): void
    {
        $container = require __DIR__ . '/../config/container.php';
        $this->tester = new ServiceTester(new Service($container->get(Router::class), $container->get(Messages::class), new ContextSerializer($container->get(Router::class))));
    }

    public function testConnectionShowsTheHomePage(): void
    {
        $this->tester->connect()->assertRoute('home')
            ->assertScreenContains('Passerelle de la Belbézienne')
            ->assertScreenContains('Code ou URL du service');
    }

    public function testSetsUpTheMinitelForTyping(): void
    {
        // Lowercase, no local echo (the gateway shows what is typed), no scroll
        self::assertStringContainsString(Keyboard::Lowercase->sequence() . LocalEcho::Off->sequence() . Scroll::Off->sequence(), $this->tester->connect()->answer()->vdt->toString());
    }

    public function testPhoneConnectionShowsTheCaller(): void
    {
        $container = require __DIR__ . '/../config/container.php';
        $tester = new ServiceTester(new Service($container->get(Router::class), $container->get(Messages::class), new ContextSerializer($container->get(Router::class))), new Terminal('CALLFROM 0102030405', 'other', '???'));

        $tester->connect()->assertLine0('Connexion de CALLFROM 0102030405');
    }

    public function testCodeOfAServiceConnectsToIt(): void
    {
        $this->tester->connect()->type('myservice')->press(FunctionKey::Send)
            ->assertConnectsTo('http://services/MyService/')
            ->assertLine0('Cnx en cours. Cnx/Fin pour revenir.');
    }

    public function testUrlConnectsToIt(): void
    {
        $this->tester->connect()->type('https://example.org/service')->press(FunctionKey::Send)
            ->assertConnectsTo('https://example.org/service');
    }

    public function testUnknownCodeStaysOnTheHomePage(): void
    {
        $this->tester->connect()->type('nope')->press(FunctionKey::Send)
            ->assertRoute('home')->assertLine0('Service inexistant');
    }

    public function testEmptyCodeAsksForOne(): void
    {
        $this->tester->connect()->press(FunctionKey::Send)
            ->assertRoute('home')->assertLine0("Saisissez un code d'accès");
    }

    public function testGuideShowsTheDirectoryByPage(): void
    {
        $this->tester->connect()->press(FunctionKey::Guide)
            ->assertRoute('directory')->assertScreenContains('Annuaire des Services')->assertScreenContains('Page 1/2')
            ->assertScreenContains('8 services')
            ->press(FunctionKey::Next)->assertScreenContains('Page 2/2')->assertScreenContains('MYSERVICE')
            ->press(FunctionKey::Next)->assertLine0('Dernière page')->assertScreenContains('Page 2/2')
            ->press(FunctionKey::Previous)->assertScreenContains('Page 1/2')
            ->press(FunctionKey::Previous)->assertLine0('Première page');
    }

    public function testRepetitionRedrawsTheCurrentPageOfTheDirectory(): void
    {
        $this->tester->connect()->press(FunctionKey::Guide)->press(FunctionKey::Next)
            ->press(FunctionKey::Refresh)->assertScreenContains('Page 2/2')->assertScreenContains('MYSERVICE');
    }

    public function testCodeInTheDirectoryConnectsToTheService(): void
    {
        $this->tester->connect()->press(FunctionKey::Guide)
            ->type('myservice')->press(FunctionKey::Send)->assertConnectsTo('http://services/MyService/');
    }

    public function testUnknownCodeInTheDirectoryStaysOnItsPage(): void
    {
        $this->tester->connect()->press(FunctionKey::Guide)->press(FunctionKey::Next)
            ->type('nope')->press(FunctionKey::Send)
            ->assertRoute('directory')->assertLine0('Service inexistant')
            // Still on page 2: Suite says it's the last one
            ->press(FunctionKey::Next)->assertLine0('Dernière page');
    }

    public function testSummaryGoesBackHome(): void
    {
        $this->tester->connect()->press(FunctionKey::Guide)->press(FunctionKey::Summary)
            ->assertRoute('home')->assertScreenContains('Code ou URL du service');
    }
}
