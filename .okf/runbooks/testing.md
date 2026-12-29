---
type: Runbook
title: Testing
description: Verify Topside stage translation, bindings, diagnostics and caching against the native compiler tools.
resource: tests/
tags: [spirv-cross, pest]
status: draft
generated: { by: codex, at: 2026-12-21T21:32:28+00:00 }
sources:
  - id: test
    resource: tests/Unit/SpirvCrossShaderCompilerTest.php
    title: SpirvCrossShaderCompilerTest
  - id: ci
    resource: .github/workflows/tests.yml
    title: tests.yml
---
# Workbench

Use PHP with ext-spirv_cross 0.12.x and matching native SPIRV-Cross tools. Install `glslang-tools` and `spirv-cross` on Debian or Ubuntu, or `glslang` and `spirv-cross` with Homebrew. From the package root run

```bash
php --ri spirv_cross
command -v glslangValidator
command -v spirv-cross
workbench="$(mktemp -d)"
cp -R composer.json phpunit.xml src config tests "$workbench/"
cd "$workbench"
composer update --prefer-stable --no-interaction --no-progress
php -d memory_limit=128M vendor/bin/pest --ci
```

Use published Topside and framework dependencies. For Linux use the `fnk` command to reach the Pi. Check the selected PHP binary and extension version explicitly. To keep the system configuration intact, use `apt-get download` for the matching PHP series and thread mode, extract with `dpkg-deb -x` and load the module from a temporary INI directory. Discard the workbench after testing.

# Coverage

The [suite](../../tests/Unit/SpirvCrossShaderCompilerTest.php) registers the framework and painting providers and requests real shader stages through ShaderCompiling. It uses glslangValidator to build SPIR-V from Topside role shaders. Compare standard targets with the native CLI using these flags.

| Target | Flags |
|---|---|
| `msl` | `--msl --msl-decoration-binding` |
| `glsl-410` | `--version 410 --no-es --no-420pack-extension --fixup-clipspace` |
| `glsl-es-300` | `--version 300 --es --fixup-clipspace` |

The SDL targets need separate binding assertions because the CLI cannot express the driver's packing rules. The suite also checks entry points, binding names, native refusals, configurable language names and cache reuse. If a CLI fails, inspect the reported command output before diagnosing the driver.

# CI

[tests.yml](../../.github/workflows/tests.yml) runs three Ubuntu 24.04 NTS jobs. Each checks its PHP series, installs the CLI tools, extracts the signed APT module into runner storage and verifies its version and native entry point before Composer. A push to main reuses only the latest completed successful default-branch push for the exact commit and workflow. Uncertain results trigger fresh tests. Tags skip the suite.
