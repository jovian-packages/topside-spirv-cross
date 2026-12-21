<?php

namespace Jovian\Painting\SpirvCross\Providers;

use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;
use Surface\Painting\Shading\ShaderCompilerManager;
use Jovian\Painting\SpirvCross\Painting\SpirvCrossShaderCompiler;

class SpirvCrossServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigs();

        $this->callAfterResolving(
            ShaderCompilerManager::class,
            fn(ShaderCompilerManager $compilers) => $compilers->extend(
                'spirv-cross',
                fn(FrameworkCore $app) => new SpirvCrossShaderCompiler(
                    $app['config']['painting.shader-compilers.spirv-cross'] ?? [],
                ),
            ),
        );
    }

    public function boot(): void
    {
        $this->publishConfigs();
    }

    protected function configs(): array
    {
        $dir = dirname(__DIR__, 2).'/config';

        return ['painting.shader-compilers.spirv-cross' => "{$dir}/spirv-cross.php"];
    }

    protected function mergeConfigs(): void
    {
        foreach ($this->configs() as $key => $path) {
            $this->mergeConfigFrom($path, $key);
        }
    }

    protected function publishConfigs(): void
    {
        $published = [];
        foreach ($this->configs() as $key => $path) {
            $published[$path] = $this->app->configPath("{$key}.php");
        }

        $this->publishes($published, 'surface-config');
    }
}
