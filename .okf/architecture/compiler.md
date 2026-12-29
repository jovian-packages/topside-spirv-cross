---
type: Module
title: Compiler
description: SpirvCrossShaderCompiler, Painting's spirv-cross shader compiler, and the provider that adds it.
resource: src/Painting/SpirvCrossShaderCompiler.php
tags: [spirv-cross, spirv, msl, glsl, painting, shaders]
status: draft
generated: { by: claude-fable/5.2, at: 2026-12-17T16:00:00-05:00 }
sources:
  - id: compiler
    resource: src/Painting/SpirvCrossShaderCompiler.php
    title: SpirvCrossShaderCompiler
  - id: provider
    resource: src/Providers/SpirvCrossServiceProvider.php
    title: SpirvCrossServiceProvider
  - id: config
    resource: config/spirv-cross.php
    title: config/spirv-cross.php
  - id: spirv
    resource: src/Spirv/
    title: ExecutionModel, Decoration
  - id: cli
    resource: https://github.com/KhronosGroup/SPIRV-Cross/blob/sdk-1.3.239.0/main.cpp
    title: SPIRV-Cross main.cpp, lines 1246-1248, 1428-1437, 1489-1501
---
# Role
* Topside's `ShaderCompiling` asks the drivers `painting.compilers` names for a route from a shader's language to the one a painter reads. This driver answers one conversion for each target: config's `source` (SPIR-V, `spirv`) to the target's name. The defaults are `msl`, `glsl-410`, `glsl-es-300`, `msl-sdl` and `glsl-sdl`.[^compiler][^config]
* Named after a compiler that makes SPIR-V, topside chains the two: a GLSL 450 source reaches MSL in two steps.
* The provider merges `config/spirv-cross.php` under `painting.shader-compilers.spirv-cross` and adds `spirv-cross` to `ShaderCompilerManager` once the manager is resolved; the creator hands the driver that config.[^provider]

# Targets
* A target is `backend`, an `SPVC_BACKEND_*` constant, and `options`, a map of `SPVC_COMPILER_OPTION_*` constants to a bool (`spvc_compiler_options_set_bool`) or anything else as an unsigned int (`spvc_compiler_options_set_uint`). Options not named keep the library's defaults. A new dialect is a new target in config.[^config]
* `msl` sets `SPVC_COMPILER_OPTION_MSL_ENABLE_DECORATION_BINDING`: a block, image or sampler at binding `b` is Metal's `buffer(b)`, `texture(b)` or `sampler(b)`, since topside hands each texture by binding. Without it SPIRV-Cross counts each kind from 0 in the order it meets them. MSL 1.2 for macOS. `glsl-410` sets version 410, not ES, and no 420pack extension. `glsl-es-300` sets version 300, ES. Both OpenGL targets set `SPVC_COMPILER_OPTION_FIXUP_DEPTH_CONVENTION`, which ends a vertex stage with `gl_Position.z = 2.0 * gl_Position.z - gl_Position.w`: a portable shader writes depth from 0 to 1 and OpenGL clips from -1. Metal's and SDL's targets clip from 0 and are left alone.

# Compiling
* A source in another language, or a target config does not name, is refused before SPIRV-Cross is called. So is a source whose length is zero or not a multiple of four bytes; the word count passed to `spvc_context_parse_spirv` is the string's length in words.
* `spvc_context_parse_spirv`, `spvc_context_create_compiler` with `SPVC_CAPTURE_MODE_TAKE_OWNERSHIP`, `spvc_compiler_set_entry_point` with the source's `entry` and the stage's `SpvExecutionModel`, the options, then `spvc_compiler_compile`.[^compiler][^spirv]
* A target's `packed`, by `SPVC_RESOURCE_TYPE_*`, gives the set a `vertex` and a `fragment` stage put that kind in. Before the options are set, each listed kind's resources (`spvc_resources_get_resource_list_for_type`) are sorted by their `Binding` decoration and numbered from 0: for MSL by `spvc_compiler_msl_add_resource_binding` as the buffer, texture and sampler index; for GLSL as the `DescriptorSet` and `Binding` decorations. This is the layout SDL's GPU API takes (`SDL_gpu.h`, `SDL_CreateGPUShader`): `msl-sdl` packs blocks and sampled images; `glsl-sdl`, GLSL 450 with `SPVC_COMPILER_OPTION_GLSL_VULKAN_SEMANTICS`, packs blocks into set 1 (vertex) or 3 (fragment) and sampled images into set 0 or 2, and `topside-glslang` makes SPIR-V of it. SPIRV-Cross's command line has no option that renumbers resources.
* For the GLSL backend alone, unless the target sets Vulkan's semantics, as the command line does when its output is not Vulkan's: `spvc_compiler_build_dummy_sampler_for_combined_images` (a sampler made is given set 0, binding 0), `spvc_compiler_build_combined_image_samplers`, and each combined sampler named `SPIRV_Cross_Combined<image><sampler>`.[^cli]
* The answer is the text in the target's name, for the same stage. Its `entry` is `spvc_compiler_get_cleansed_entry_point_name`: `main0` in MSL, `main` in GLSL.
* A GLSL target's answer carries `bindings`: the name of each uniform block (`SPVC_RESOURCE_TYPE_UNIFORM_BUFFER`) and sampler (`SPVC_RESOURCE_TYPE_SAMPLED_IMAGE`) by its `Binding` decoration, and each joined sampler's name at its image's binding. A painter whose dialect has no binding qualifier binds by them. Another backend's answer carries none, but a packed one's: a packed answer's `bindings` names each listed resource at the binding the module had before it was renumbered.
* The module's names are kept: block `Paint` and sampler `image` of a role shader are a uniform block `Paint` and `uniform sampler2D image` in both GLSL targets, where a painter binds by name. The `glsl-410` target sets `SPVC_COMPILER_OPTION_GLSL_ENABLE_420PACK_EXTENSION` false: with the library's default, a `binding` qualifier is written into every block and sampler, with only the `#extension` line guarded, and a 4.1 context without `GL_ARB_shading_language_420pack`, such as macOS's, refuses it.
* One `spvc_context`, made at the first compile. `spvc_context_release_allocations` after each compile; `release()`, which topside calls at shutdown, destroys it.

# Refusals
* Any step that does not answer `SPVC_SUCCESS` answers null. `refusal()` gives `spvc_context_get_last_error_string`, trimmed; topside logs it as `Shader compiler [spirv-cross] refused a <stage> source from [<source>] to [<target>]: <error>`. Thirty-two zero bytes are refused with `Invalid SPIRV format`.

# Evidence
* The module `glslangValidator -V` makes of each of topside's `RoleShaders` sources (one vertex, six fragment) is written in all three targets as the bytes `spirv-cross` writes with `--msl`, `--version 410 --no-es --no-420pack-extension` and `--version 300 --es`: SPIRV-Cross 1.4.370.0 on the Mac, Homebrew PHP 8.4 NTS and ZTS; Debian trixie's 2021.01.15+1.4.304.1 on the fnk Pi, PHP 8.4 ZTS. A 330 default for `glsl-410` fails two tests.
* Every role shader's stages, written as `msl-sdl` and `glsl-sdl`, have their block at `[[buffer(0)]]` and `set = 1` or `3, binding = 0`, and their textures from `[[texture(0)]]`/`[[sampler(0)]]` and `set = 2, binding = 0`; both answers name the same bindings. Numbering Metal's textures by binding fails the test. 6 passed on Homebrew PHP 8.4 NTS and ZTS, 2026-12-17.
* With `topside-glslang` named before it, every role shader's two stages reach `spirv`, `msl`, `glsl-410` and `glsl-es-300` from GLSL 450, 48 of 48, nothing logged: a script in a workbench on the Mac, 2026-12-16. The suite itself loads no other jovian package.

[^compiler]: SpirvCrossShaderCompiler
[^provider]: SpirvCrossServiceProvider
[^config]: config/spirv-cross.php
[^spirv]: ExecutionModel, Decoration
[^cli]: SPIRV-Cross main.cpp, lines 1246-1248, 1428-1437, 1489-1501
