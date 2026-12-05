<?php

declare(strict_types=1);

use App\Support\Modules\ModuleCatalog;
use Illuminate\Console\Command;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Tests\Support\WithoutDatabase;
use Tests\TestCase;

uses(TestCase::class, WithoutDatabase::class);

beforeEach(function (): void {
    $this->catalog = Mockery::mock(ModuleCatalog::class);
    $this->catalog->allows('has')->andReturnUsing(fn (string $module): bool => $module === 'nubos/charge');
    $this->files = Mockery::mock(Filesystem::class);
    $this->files->allows('isDirectory')->andReturnTrue();
    $this->app->instance(ModuleCatalog::class, $this->catalog);
    $this->app->instance(Filesystem::class, $this->files);
});

it('refuses a path that leaves the frontend folder of the module and copies nothing', function (): void {
    $this->files->shouldNotReceive('copy');

    expect(Artisan::call('modules:publish-frontend', ['module' => 'nubos/charge', 'paths' => ['../../../.env']]))->toBe(Command::FAILURE);

    expect(Artisan::call('modules:publish-frontend', ['module' => 'nubos/charge', 'paths' => ['domains/../../../../.env']]))->toBe(Command::FAILURE);
});

it('refuses a package that is not an installed module and copies nothing', function (): void {
    $this->files->shouldNotReceive('copy');

    expect(Artisan::call('modules:publish-frontend', ['module' => 'nubos/unknown', 'paths' => ['index.ts']]))->toBe(Command::FAILURE);

    expect(Artisan::call('modules:publish-frontend', ['module' => '../nubos', 'paths' => ['index.ts']]))->toBe(Command::FAILURE);
});
