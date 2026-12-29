<?php

use Voyager\Config\Repository;
use Voyager\Core\RenderedInstance;
use Surface\Painting\PaintingServiceProvider;
use Surface\Painting\Shading\ShaderCompiling;
use Surface\Contracts\Painting\Shading\Shader;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Contracts\Painting\Shading\ShaderSource;
use Jovian\Painting\SpirvCross\Tests\Fixtures\RecordingLog;
use Jovian\Painting\SpirvCross\Providers\SpirvCrossServiceProvider;

/*
 * Each test does what an application does: topside's painting provider and this package's are
 * registered, config names spirv-cross among the compilers, and a painter asks for a shader's stage
 * in the language it reads. The modules are the ones glslangValidator -V makes of topside's role
 * shaders, as a compiler before this one in the chain hands them over.
 */

beforeEach(function () {
    $app = new RenderedInstance(dirname(__DIR__, 2));
    $app->registerInstance('config', new Repository([
        'painting' => require dirname(__DIR__, 2).'/vendor/venusian/topside/config/painting.php',
    ]));
    $app['config']['painting.compilers'] = ['spirv-cross'];
    $app['config']['painting.shader-cache'] = null;
    $app->registerInstance('log', new RecordingLog());
    (new PaintingServiceProvider($app))->register();
    (new SpirvCrossServiceProvider($app))->register();

    test()->app = $app;
    test()->files = [];
});

afterEach(function () {
    ShaderCompiling::close();
    array_map('unlink', test()->files);
});

/**
 * The file glslangValidator -V writes for one of topside's role shader sources.
 */
function moduleFile(string $source): string
{
    $file = dirname(__DIR__, 2)."/vendor/venusian/topside/src/Surface/Painting/Testing/Shaders/{$source}";
    $out = tempnam(sys_get_temp_dir(), 'spv');
    if ($out === false) {
        throw new RuntimeException('Cannot create a temporary SPIR-V module.');
    }
    test()->files = [...test()->files, $out];
    exec('glslangValidator -V '.escapeshellarg($file).' -o '.escapeshellarg($out).' 2>&1', $lines, $status);
    if ($status !== 0) {
        throw new RuntimeException("glslangValidator failed for {$source}\n".implode("\n", $lines));
    }

    return $out;
}

/**
 * What SPIRV-Cross's own command line writes for the module with these flags.
 */
function crossed(string $module, string $flags): string
{
    exec('spirv-cross '.escapeshellarg($module).' '.$flags.' 2>&1', $lines, $status);

    if ($status !== 0) {
        throw new RuntimeException("spirv-cross failed with {$flags}\n".implode("\n", $lines));
    }

    return implode("\n", $lines)."\n";
}

/**
 * A shader whose portable source is the module, as a compiler that makes SPIR-V answers it.
 */
function moduleShader(string $module, ShaderStage $stage, string $language = 'spirv'): Shader
{
    return new Shader('module', ShaderRole::SOLID, [
        new ShaderSource($language, $stage, (string) file_get_contents($module)),
    ]);
}

it('writes every role shader\'s module in each language as SPIRV-Cross\'s command line does', function () {
    $flags = ['msl' => '--msl --msl-decoration-binding', 'glsl-410' => '--version 410 --no-es --no-420pack-extension --fixup-clipspace', 'glsl-es-300' => '--version 300 --es --fixup-clipspace'];
    $sources = ['role.vert' => ShaderStage::VERTEX];

    foreach (ShaderRole::cases() as $role) {
        $sources["{$role->value}.frag"] = ShaderStage::FRAGMENT;
    }

    foreach ($sources as $source => $stage) {
        $module = moduleFile($source);
        $shader = moduleShader($module, $stage);

        foreach ($flags as $language => $flag) {
            $written = ShaderCompiling::source($shader, $language, $stage);

            expect($written)->not->toBeNull()
                ->and($written->language)->toBe($language)
                ->and($written->stage)->toBe($stage)
                ->and($written->code)->not->toBe('')
                ->and($written->code)->toBe(crossed($module, $flag));
        }
    }

    expect(test()->app['log']->warnings)->toBe([]);
});

it('answers the entry a language starts the stage in, and each dialect\'s own version line', function () {
    $shader = moduleShader(moduleFile('image.frag'), ShaderStage::FRAGMENT);
    $msl = ShaderCompiling::source($shader, 'msl', ShaderStage::FRAGMENT);
    $core = ShaderCompiling::source($shader, 'glsl-410', ShaderStage::FRAGMENT);
    $es = ShaderCompiling::source($shader, 'glsl-es-300', ShaderStage::FRAGMENT);

    expect($msl->entry)->toBe('main0')
        ->and($msl->code)->toContain('fragment main0_out main0(')
        ->and($msl->code)->toContain('constant Paint& paint [[buffer(0)]], texture2d<float> image [[texture(1)]], sampler imageSmplr [[sampler(1)]]')
        ->and($core->entry)->toBe('main')
        ->and($core->code)->toStartWith("#version 410\n")
        ->and($core->code)->toContain('uniform sampler2D image;')
        ->and($core->code)->toContain("layout(std140) uniform Paint\n")
        ->and($core->code)->not->toContain('binding')
        ->and($es->entry)->toBe('main')
        ->and($es->code)->toStartWith("#version 300 es\n")
        ->and($es->code)->toContain('uniform highp sampler2D image;');
});

it('maps a portable shader\'s depth onto OpenGL\'s clip space, in the vertex stage alone, and leaves Metal\'s as it is', function () {
    $vertex = moduleShader(moduleFile('role.vert'), ShaderStage::VERTEX);
    $fragment = moduleShader(moduleFile('image.frag'), ShaderStage::FRAGMENT);
    $fixed = 'gl_Position.z = 2.0 * gl_Position.z - gl_Position.w;';

    expect(ShaderCompiling::source($vertex, 'glsl-410', ShaderStage::VERTEX)->code)->toContain($fixed)
        ->and(ShaderCompiling::source($vertex, 'glsl-es-300', ShaderStage::VERTEX)->code)->toContain($fixed)
        ->and(ShaderCompiling::source($fragment, 'glsl-410', ShaderStage::FRAGMENT)->code)->not->toContain('gl_Position')
        ->and(ShaderCompiling::source($vertex, 'msl', ShaderStage::VERTEX)->code)->not->toContain('2.0 * ')
        ->and(ShaderCompiling::source($vertex, 'glsl-sdl', ShaderStage::VERTEX)->code)->not->toContain($fixed);
});

it('names the block and the sampler at each binding for GLSL, which has no binding numbers, and not for Metal', function () {
    $fragment = moduleShader(moduleFile('image.frag'), ShaderStage::FRAGMENT);
    $vertex = moduleShader(moduleFile('role.vert'), ShaderStage::VERTEX);

    expect(ShaderCompiling::source($fragment, 'glsl-410', ShaderStage::FRAGMENT)->bindings)->toBe([0 => 'Paint', 1 => 'image'])
        ->and(ShaderCompiling::source($fragment, 'glsl-es-300', ShaderStage::FRAGMENT)->bindings)->toBe([0 => 'Paint', 1 => 'image'])
        ->and(ShaderCompiling::source($vertex, 'glsl-410', ShaderStage::VERTEX)->bindings)->toBe([0 => 'Paint'])
        ->and(ShaderCompiling::source($fragment, 'msl', ShaderStage::FRAGMENT)->bindings)->toBe([]);
});

it('numbers every role shader\'s block and texture from 0 as SDL\'s GPU API takes them, and names the bindings they had', function () {
    $sources = ['role.vert' => ShaderStage::VERTEX];

    foreach (ShaderRole::cases() as $role) {
        $sources["{$role->value}.frag"] = ShaderStage::FRAGMENT;
    }

    foreach ($sources as $source => $stage) {
        $shader = moduleShader(moduleFile($source), $stage);
        $msl = ShaderCompiling::source($shader, 'msl-sdl', $stage);
        $glsl = ShaderCompiling::source($shader, 'glsl-sdl', $stage);
        $textures = array_values(array_filter($glsl->bindings, fn (int $binding) => $binding > 0, ARRAY_FILTER_USE_KEY));
        $block = ($stage === ShaderStage::VERTEX) ? 1 : 3;

        expect($msl->bindings)->toBe($glsl->bindings)
            ->and($glsl->code)->toStartWith("#version 450\n");

        // The coverage shader writes no colour and reads no block.
        if (isset($glsl->bindings[0])) {
            expect($glsl->bindings[0])->toBe('Paint')
                ->and($msl->code)->toContain('constant Paint& paint [[buffer(0)]]')
                ->and($glsl->code)->toContain("layout(set = {$block}, binding = 0, std140) uniform Paint\n");
        }

        foreach ($textures as $slot => $name) {

            expect($msl->code)->toContain("texture2d<float> {$name} [[texture({$slot})]], sampler {$name}Smplr [[sampler({$slot})]]")
                ->and($glsl->code)->toContain("layout(set = 2, binding = {$slot}) uniform sampler2D {$name};");
        }
    }

    expect(test()->app['log']->warnings)->toBe([]);
});

it('draws nothing from a module SPIRV-Cross refuses, and logs SPIRV-Cross\'s own words', function () {
    $shader = new Shader('broken', ShaderRole::SOLID, [
        new ShaderSource('spirv', ShaderStage::FRAGMENT, str_repeat("\x00", 32)),
    ]);

    expect(ShaderCompiling::source($shader, 'msl', ShaderStage::FRAGMENT))->toBeNull()
        ->and(test()->app['log']->logged('Shader compiler [spirv-cross] refused a fragment source from [spirv] to [msl]: Invalid SPIRV format'))->toBeTrue();
});

it('answers the languages config names, with the options config gives each', function () {
    test()->app['config']['painting.shader-compilers.spirv-cross.source'] = 'spv';
    test()->app['config']['painting.shader-compilers.spirv-cross.targets'] = [
        'gl3' => ['backend' => SPVC_BACKEND_GLSL, 'options' => [SPVC_COMPILER_OPTION_GLSL_VERSION => 330, SPVC_COMPILER_OPTION_GLSL_ES => false]],
    ];
    $shader = moduleShader(moduleFile('solid.frag'), ShaderStage::FRAGMENT, 'spv');

    expect(ShaderCompiling::reaches('spv', 'gl3'))->toBeTrue()
        ->and(ShaderCompiling::source($shader, 'gl3', ShaderStage::FRAGMENT)?->code)->toStartWith("#version 330\n")
        ->and(ShaderCompiling::reaches('spirv', 'msl'))->toBeFalse();
});

it('keeps what it compiled for the next boot, which answers the same', function () {
    $folder = sys_get_temp_dir().'/spirv-cross-cache-'.bin2hex(random_bytes(6));
    test()->app['config']['painting.shader-cache'] = $folder;
    $shader = moduleShader(moduleFile('image.frag'), ShaderStage::FRAGMENT);
    $language = 'glsl-410';
    $compiled = ShaderCompiling::source($shader, $language, ShaderStage::FRAGMENT);
    $kept = glob("{$folder}/*.shader");
    ShaderCompiling::close();
    $again = ShaderCompiling::source($shader, $language, ShaderStage::FRAGMENT);

    expect($kept)->toHaveCount(1)
        ->and(glob("{$folder}/*"))->toBe($kept)
        ->and($again)->toEqual($compiled)
        ->and(test()->app['log']->warnings)->toBe([]);

    array_map(unlink(...), $kept);
    rmdir($folder);
});
