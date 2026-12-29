# Log

## 2026-12-28

* **0.12.1** in composer.json. The published 0.12.0 is the version before this change.
* **OpenGL's depth.** `glsl-410` and `glsl-es-300` set `SPVC_COMPILER_OPTION_FIXUP_DEPTH_CONVENTION`: a portable shader's depth, 0 to 1, is mapped onto OpenGL's clip space, -1 to 1, in the vertex stage. An application that published this config keeps its own targets and adds the option there. The build name the cache goes by now covers the targets in use, the built-in ones too, so nothing compiled without the option is read back. 8 passed on the Mac, PHP 8.4 ZTS. [compiler](architecture/compiler.md)

## 2026-12-21

* **CI and diagnostics** now use the published extension and Topside packages, three Ubuntu PHP jobs and explicit failures for both command-line tools. Seven tests and 167 assertions passed per run on the fnk Pi with PHP 8.4–8.6 NTS and 8.6 ZTS, and on macOS with PHP 8.4 NTS and ZTS. See [testing](runbooks/testing.md).

* **0.12.0**: promoted to topside's 0.12 line: every requirement and the branch alias at 0.12, Pest 5, CI on the 0.12.x branches. The suite had no performance tests to remove.

## 2026-12-17

* The driver implements topside's `NamesItsBuild`, so what it compiled is kept on disk for the next boot. The suite turns the cache off, and one test covers it. 7 passed on the Mac and on `fnk`. [compiler](architecture/compiler.md)
* **SDL's layout**: a target may list `packed` resource kinds, each numbered from 0 in the order of its bindings, into the set a stage gives it. `msl-sdl` and `glsl-sdl` are the defaults SDL's GPU API needs: MSL indices from 0, and Vulkan GLSL with blocks in set 1 or 3 and textures in set 0 or 2, which `topside-glslang` makes SPIR-V of. A packed answer names the bindings the module had. Checked by drawing a role shader through SDL's Metal and Vulkan drivers on the Mac, `fnk`, `gamingpc` and `jetson-zts`. 6 passed on Homebrew PHP 8.4 NTS and ZTS. [compiler](architecture/compiler.md)

* **GLSL 4.10 with no 420pack**: the `glsl-410` target sets `SPVC_COMPILER_OPTION_GLSL_ENABLE_420PACK_EXTENSION` false. With the default, SPIRV-Cross wrote `layout(binding = 0, std140)` and macOS's OpenGL 4.1 refused it: `Unknown identifier 'binding' in layout`. The test compares with `--version 410 --no-es --no-420pack-extension`. [compiler](architecture/compiler.md)

* **Names by binding**: a GLSL target's answer carries `ShaderSource::$bindings`, the name of each uniform block and sampler by its `Binding` decoration (a joined sampler at its image's), since GLSL 4.10 and ES 3.00 have no binding qualifier and a painter binds by name. The text written is unchanged; MSL's answer carries none. A role shader's fragment stage answers `[0 => 'Paint', 1 => 'image']`. 5 passed on Homebrew PHP 8.4 ZTS. [compiler](architecture/compiler.md)

* **MSL by binding**: the `msl` target sets `SPVC_COMPILER_OPTION_MSL_ENABLE_DECORATION_BINDING`, so a block, image or sampler at binding `b` is Metal's `buffer(b)`, `texture(b)` or `sampler(b)`; topside hands each texture by binding. The test compares with `spirv-cross --msl --msl-decoration-binding`, and checks the image role's image at `texture(1)`. 4 passed on Homebrew PHP 8.4 NTS and ZTS. [compiler](architecture/compiler.md)

## 2026-12-16

* **0.11.6**: the `spirv-cross` shader compiler for topside's Painting, on ext-spirv-cross. SPIR-V, under the name config gives (`spirv`), to each target config names: `msl`, `glsl-410`, `glsl-es-300`, a backend and compiler options each. The `spirv-cross` command's defaults; GLSL targets get combined samplers as the command makes them. The answer's entry is the target's (`main0` in MSL). A refusal answers SPIRV-Cross's last error. [compiler](architecture/compiler.md)
* Created the bundle. README, SECURITY.md and AGENTS.md in the house style; `.github/workflows/tests.yml`. 4 passed on Homebrew PHP 8.4 NTS and ZTS, SPIRV-Cross 1.4.370.0; 4 passed on Debian trixie aarch64, PHP 8.4 ZTS, SPIRV-Cross 2021.01.15+1.4.304.1. A 330 default for `glsl-410` fails two tests. [testing](runbooks/testing.md)
