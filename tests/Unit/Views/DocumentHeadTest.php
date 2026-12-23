<?php

declare(strict_types=1);

use App\Contracts\Views\DocumentHeadInterface;
use App\Support\Views\DocumentHeads;
use Illuminate\Contracts\View\Factory;
use Illuminate\Foundation\Vite;
use Illuminate\Support\HtmlString;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->vite = Mockery::mock(Vite::class);
    $this->app->instance(Vite::class, $this->vite);

    $this->render = function (?HtmlString $contributedHead): string {
        $head = Mockery::mock(DocumentHeadInterface::class);
        $head->shouldReceive('headFor')->andReturn($contributedHead);
        $this->app->instance(DocumentHeads::class, new DocumentHeads([$head]));

        return $this->app->make(Factory::class)->make('app', ['page' => ['component' => 'Page', 'props' => [], 'url' => '/']])->render();
    };
});

afterEach(function (): void {
    Mockery::close();
});

it('requests no fonts or scripts of the application when a site brings its own head', function (): void {
    $this->vite->shouldNotReceive('fonts');
    $this->vite->shouldNotReceive('__invoke');

    $html = ($this->render)(new HtmlString('<title>Public site</title>'));

    expect($html)->toContain('<title>Public site</title>')
        ->and(substr_count($html, '<title'))->toBe(1);
});

it('delivers the title, the fonts and the entry of the application without a contributed head', function (): void {
    $this->vite->shouldReceive('fonts')->once()->andReturn(new HtmlString('<link data-fonts>'));
    $this->vite->shouldReceive('__invoke')->once()->with(['resources/css/app.css', 'resources/js/app.ts'])->andReturn(new HtmlString('<script data-entry></script>'));

    expect(($this->render)(null))->toContain('<title', '<link data-fonts>', '<script data-entry></script>');
});
