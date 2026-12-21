# Agent guidance — jovian/topside-spirv-cross

1. **Read [`.okf/index.md`](.okf/index.md) first.** Open only the concepts the change touches.
2. **The contract is Topside's** (`Surface\Contracts\Painting\Shading\ShaderCompiler`, `ShaderSource`, `ShaderConversion`). Ask before assuming a change to it.
3. **Preserve target semantics.** Match native CLI output for standard MSL, desktop GLSL and ES GLSL. Keep desktop 420pack disabled. Preserve the target entry point and reflected binding names. The SDL targets intentionally repack resources before compilation and retain the original binding map. Never rewrite the emitted text.
4. **Keep languages configurable.** Read the source name and targets from [the driver config](config/spirv-cross.php). Add dialects through backend and option entries. Keep boolean and unsigned integer options distinct.
5. **Keep Topside in control.** Preserve registration through the shader compiler manager, the painting-thread provider, the build identifier used by the cache and the native diagnostic returned by `refusal()`.
6. **Keep the package independent.** Use the declared Surface and Voyager components and ext-spirv_cross. Keep sibling Jovian packages and FFI out of production and tests. Ask Angel before changing extension bindings.
7. **Test through ShaderCompiling.** Follow [the runbook](.okf/runbooks/testing.md). Use real role shaders and native CLI output. Keep performance thresholds and machine-specific expectations out of the suite. Run in disposable copies on macOS and Linux via `fnk`. Leave no generated dependencies, lock files or scratch files in this checkout.
8. **Preserve the three Ubuntu jobs.** Verify PHP 8.4, 8.5 and 8.6, the native extension and both CLI tools. Keep branch-only pushes, exact-commit reuse on main, cancellation of superseded runs and manual full runs.
9. **Maintain the package notes.** Keep README, security guidance and the relevant knowledge notes and log current with changes to the 0.12 line.
