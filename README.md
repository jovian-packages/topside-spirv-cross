# jovian/topside-spirv-cross

Translate SPIR-V shader stages to Metal Shading Language or GLSL through [Venusian Topside](https://github.com/VenusianPHP/topside). The `spirv-cross` driver returns source text, the target entry point and the binding names a painter needs. Two additional targets pack resources for SDL's GPU API.

## Requirements

- Linux or macOS with PHP `~8.4.27 || ^8.5.12`, including PHP 8.6.
- [ext-spirv_cross](https://github.com/php-io-extensions/spirv-cross) `^0.12.0` and the Topside 0.12 components declared in [composer.json](composer.json).

## Install

Choose the native package for your PHP version and thread mode. These examples use PHP 8.4 NTS.

| Platform | Command |
|---|---|
| macOS with [Homebrew](https://github.com/php-io-extensions/homebrew-tap) | `brew install php-io-extensions/tap/php8.4-spirv-cross` |
| Debian or Ubuntu with the [APT repository](https://github.com/php-io-extensions/apt) configured | `sudo apt install php8.4-spirv-cross` |

Check the loaded module and install the driver from your Topside application once the Composer release is available.

```bash
php --ri spirv_cross
composer require jovian/topside-spirv-cross:^0.12.0
```

Venusian discovers [SpirvCrossServiceProvider](src/Providers/SpirvCrossServiceProvider.php) through Composer. For shaders that already contain SPIR-V, set `SHADER_COMPILERS=spirv-cross`. If your application starts with GLSL and registers a compiler that produces SPIR-V, list that compiler first, for example `SHADER_COMPILERS=glslang,spirv-cross`.

## Usage

In a bootstrapped application, ask Topside for the fragment stage of a shader containing a SPIR-V module. Here `$module` holds its binary bytes.

```php
use Surface\Contracts\Painting\Shading\Shader;
use Surface\Contracts\Painting\Shading\ShaderRole;
use Surface\Contracts\Painting\Shading\ShaderSource;
use Surface\Contracts\Painting\Shading\ShaderStage;
use Surface\Painting\Shading\ShaderCompiling;

$shader = new Shader('solid', ShaderRole::SOLID, [
    new ShaderSource('spirv', ShaderStage::FRAGMENT, $module),
]);

$stage = ShaderCompiling::source($shader, 'msl', ShaderStage::FRAGMENT);
if ($stage === null) {
    throw new RuntimeException('Could not translate the fragment shader. See the application log.');
}

$entry = $stage->entry;
$source = $stage->code;
```

Use the returned entry point when compiling the target source. For example, SPIRV-Cross can rename `main` to `main0` for Metal.

## Config

The [driver configuration](config/spirv-cross.php) lives under `painting.shader-compilers.spirv-cross`. Its `source` defaults to `spirv` and can be renamed with `SPIRV_CROSS_SOURCE_LANGUAGE`. Match that name to the output of the previous compiler.

| Target | Output and resource layout |
|---|---|
| `msl` | Metal uses the module's binding numbers for buffers, textures and samplers. |
| `glsl-410` | Desktop GLSL 4.10 with 420pack disabled. The painter binds resources by name. Depth from 0 to 1 is mapped onto OpenGL's clip space. |
| `glsl-es-300` | GLSL ES 3.00 with block and sampler names indexed by binding. Depth is mapped as for `glsl-410`. |
| `msl-sdl` | Metal buffers, textures and samplers each start at index zero in original binding order. |
| `glsl-sdl` | GLSL 450 with Vulkan semantics. Vertex blocks use set 1 and fragment blocks set 3. Sampled images use sets 0 and 2 respectively. A subsequent compiler can turn this GLSL into SPIR-V. |

A new dialect is a target in `targets`. Select an `SPVC_BACKEND_*` and supply `SPVC_COMPILER_OPTION_*` values as booleans or unsigned integers. The optional `packed` map describes resource types and sets by stage. Unspecified options retain the library defaults.

## Behaviour

- **Bindings.** For desktop and ES GLSL, the driver joins separate images and samplers and records the combined name at the image's binding. Packed targets retain the original binding names in `$stage->bindings` even after renumbering. Standard MSL needs no name map.
- **Refusals.** The driver rejects empty modules and partial 32-bit words before parsing. When SPIRV-Cross refuses a module, Topside logs its diagnostic and the requested conversion.
- **Lifetime and cache.** The driver reuses one context and releases its allocations after each compilation. Topside can cache results under `painting.shader-cache`. The build identifier includes the native version, revision and driver configuration.

## Testing

The suite uses `glslangValidator` to compile Topside's role shaders and the `spirv-cross` CLI to check output. Install `glslang-tools` and `spirv-cross` on Debian or Ubuntu, or `glslang` and `spirv-cross` with Homebrew. In a disposable checkout run

```bash
composer install
php -d memory_limit=128M vendor/bin/pest --ci
```

See the [testing runbook](.okf/runbooks/testing.md), [security policy](SECURITY.md) and [MIT license](LICENSE).
