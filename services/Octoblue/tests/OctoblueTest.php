<?php

declare(strict_types=1);

namespace Octoblue\Tests;

use MiniPaviService\Minitel\FunctionKey;
use MiniPaviService\Core\Router;
use MiniPaviService\Core\ContextSerializer;
use MiniPaviService\Core\Service;
use MiniPaviService\Message\Messages;
use MiniPaviService\Testing\ServiceTester;
use MiniPaviService\Minitel\Keyboard;
use MiniPaviService\Minitel\LocalEcho;
use MiniPaviService\Minitel\Scroll;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Sessions of a user on Octoblue, as served (config/container.php)
 */
final class OctoblueTest extends TestCase
{
    private ServiceTester $tester;

    protected function setUp(): void
    {
        $container = require __DIR__ . '/../config/container.php';
        $this->tester = new ServiceTester(new Service($container->get(Router::class), $container->get(Messages::class), new ContextSerializer($container->get(Router::class))));
    }

    public function testConnectionShowsTheMenu(): void
    {
        $this->tester->connect()->assertRoute('home')
            ->assertScreenContains('OCTOBLUE STUDIO')
            ->assertScreenContains('Créateurs de Jeux')
            ->assertScreenContains('2  Nos jeux');
    }

    public function testSetsUpTheMinitelForTyping(): void
    {
        // Lowercase, no local echo (the gateway shows what is typed), no scroll
        self::assertStringContainsString(Keyboard::Lowercase->sequence() . LocalEcho::Off->sequence() . Scroll::Off->sequence(), $this->tester->connect()->answer()->vdt->toString());
    }

    /**
     * @return iterable<string, array{list<string>, string, string}>
     */
    public static function articles(): iterable
    {
        yield 'about' => [['1'], 'about', 'home'];
        yield 'team' => [['3'], 'team', 'home'];
        yield 'news' => [['4'], 'news', 'home'];
        yield 'follow' => [['5'], 'follow', 'home'];
        yield 'twin-pine-falls' => [['2', '1'], 'twin-pine-falls', 'games'];
        yield 'la-caverne-aux-mille-et-un-genies' => [['2', '2'], 'la-caverne-aux-mille-et-un-genies', 'games'];
        yield 'alien-wipeout' => [['2', '3'], 'alien-wipeout', 'games'];
    }

    /**
     * Every choice of the menus leads to an article, whose Sommaire goes back to its menu
     *
     * @param list<string> $choices
     */
    #[DataProvider('articles')]
    public function testEveryArticleCanBeReadFromItsMenu(array $choices, string $route, string $menu): void
    {
        $this->tester->connect();
        foreach ($choices as $choice) {
            $this->tester->type($choice)->press(FunctionKey::Send);
        }

        $this->tester->assertRoute($route)->assertScreenContains('Page 1/')
            ->press(FunctionKey::Summary)->assertRoute($menu);
    }

    public function testArticleIsReadByPage(): void
    {
        $this->tester->connect()->type('2')->press(FunctionKey::Send)->type('1')->press(FunctionKey::Send)
            ->assertScreenContains('Twin Pine Falls')->assertScreenContains('Page 1/5')
            ->press(FunctionKey::Previous)->assertLine0('Première page')
            ->press(FunctionKey::Next)->assertScreenContains('Page 2/5')
            ->press(FunctionKey::Send)->assertScreenContains('Page 3/5')
            ->press(FunctionKey::Previous)->assertScreenContains('Page 2/5')
            ->press(FunctionKey::Next)->press(FunctionKey::Next)->press(FunctionKey::Next)->assertScreenContains('Page 5/5')
            ->press(FunctionKey::Next)->assertLine0('Dernière page');
    }

    public function testGamesMenuGoesBackHome(): void
    {
        $this->tester->connect()->type('2')->press(FunctionKey::Send)
            ->assertRoute('games')->assertScreenContains('Nos Jeux')->assertScreenContains('Alien Wipeout')
            ->press(FunctionKey::Summary)->assertRoute('home')->assertScreenContains('Qui sommes-nous ?');
    }

    public function testUnknownChoiceStaysOnTheMenu(): void
    {
        $this->tester->connect()->type('9')->press(FunctionKey::Send)
            ->assertRoute('home')->assertLine0('Choix inconnu');
    }

    public function testNoChoiceAsksForOne(): void
    {
        $this->tester->connect()->press(FunctionKey::Send)
            ->assertRoute('home')->assertLine0('Tapez un numéro puis Envoi');
    }
}
