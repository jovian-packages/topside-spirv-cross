<?php

namespace Jovian\Painting\SpirvCross\Painting;

use spvc_context;
use spvc_compiler;
use spvc_reflected_resource;
use spvc_msl_resource_binding;
use Jovian\Painting\SpirvCross\Spirv\Decoration;
use Jovian\Painting\SpirvCross\Spirv\ExecutionModel;
use Surface\Contracts\Painting\Shading\ShaderSource;
use Surface\Contracts\Painting\Shading\NamesItsBuild;
use Surface\Contracts\Painting\Shading\ShaderCompiler;
use Surface\Contracts\Painting\Shading\ShaderConversion;

/**
 * SPIRV-Cross as a shader compiler: a SPIR-V module in, the same stage out in each language config
 * names, with the defaults of SPIRV-Cross's own command line. Its config says what SPIR-V is called,
 * and for each target its name, its backend and the options that differ from the library's.
 */
class SpirvCrossShaderCompiler implements ShaderCompiler, NamesItsBuild
{
    private ?spvc_context $context = null;

    private ?string $refusal = null;

    /**
     * @param array{source?: string, targets?: array<string, array{backend?: int, options?: array<int, bool|int>, packed?: array<int, array<string, int>>}>} $config
     */
    public function __construct(
        private readonly array $config = [],
    ) {}

    public function conversions(): array
    {
        $results = [];

        foreach (array_keys($this->targets()) as $target) {
            $results[] = new ShaderConversion($this->source(), (string) $target);
        }

        return $results;
    }

    public function compile(ShaderSource $source, string $to): ?ShaderSource
    {
        $results = null;
        $this->refusal = null;
        $target = $this->targets()[$to] ?? null;
        $bytes = strlen($source->code);

        if (($source->language !== $this->source()) || is_null($target)) {
            $names = implode(', ', array_keys($this->targets()));
            $this->refusal = "SPIRV-Cross compiles [{$this->source()}] to [{$names}], not [{$source->language}] to [{$to}].";
        } elseif (($bytes === 0) || ($bytes % 4 !== 0)) {
            $this->refusal = "A SPIR-V module is whole 32-bit words, and this source is {$bytes} bytes.";
        } elseif ($this->open()) {
            $results = $this->cross($source, $to, $target);
            spvc_context_release_allocations($this->context);
        }

        return $results;
    }

    public function build(): string
    {
        spvc_get_version($major, $minor, $patch);

        return "{$major}.{$minor}.{$patch} ".spvc_get_commit_revision_and_timestamp().' '.serialize([$this->source(), $this->targets()]);
    }

    public function refusal(): ?string
    {
        return $this->refusal;
    }

    public function release(): void
    {
        if (!is_null($this->context)) {
            spvc_context_destroy($this->context);
            $this->context = null;
        }
    }

    /**
     * @param array{backend?: int, options?: array<int, bool|int>, packed?: array<int, array<string, int>>} $target
     */
    private function cross(ShaderSource $source, string $to, array $target): ?ShaderSource
    {
        $results = null;
        $backend = $target['backend'] ?? SPVC_BACKEND_GLSL;
        $model = ExecutionModel::of($source->stage)->value;
        $packed = $target['packed'] ?? [];
        $options = $target['options'] ?? [];
        $vulkan = (bool) ($options[SPVC_COMPILER_OPTION_GLSL_VULKAN_SEMANTICS] ?? false);
        $bindings = [];

        $made = (spvc_context_parse_spirv($this->context, $source->code, intdiv(strlen($source->code), 4), $ir) === SPVC_SUCCESS)
            && (spvc_context_create_compiler($this->context, $backend, $ir, SPVC_CAPTURE_MODE_TAKE_OWNERSHIP, $compiler) === SPVC_SUCCESS)
            && (spvc_compiler_set_entry_point($compiler, $source->entry, $model) === SPVC_SUCCESS)
            && (empty($packed) || $this->pack($compiler, $backend, $source, $packed, $bindings))
            && $this->configure($compiler, $options)
            && (($backend !== SPVC_BACKEND_GLSL) || $vulkan || $this->combine($compiler))
            && (spvc_compiler_compile($compiler, $code) === SPVC_SUCCESS);

        if ($made) {
            $entry = spvc_compiler_get_cleansed_entry_point_name($compiler, $source->entry, $model);
            $results = new ShaderSource(
                $to,
                $source->stage,
                $code,
                $entry ?? $source->entry,
                match (true) {
                    !empty($packed) => $bindings,
                    $backend === SPVC_BACKEND_GLSL => $this->bindings($compiler),
                    default => [],
                },
            );
        } else {
            $said = trim(spvc_context_get_last_error_string($this->context));
            $this->refusal = ($said === '') ? 'SPIRV-Cross refused the module and said nothing.' : $said;
        }

        return $results;
    }

    /**
     * Numbers each kind of resource the target lists from 0, in the order of its bindings in the
     * module, as SDL's GPU API takes them: for MSL as Metal's buffer, texture and sampler indices, for
     * GLSL as the binding in the set the kind is given for the stage. $bindings is filled with the
     * name at each binding the module had before.
     *
     * @param array<int, array<string, int>> $packed by SPVC_RESOURCE_TYPE_*, the set for each stage
     * @param array<int, string> $bindings
     */
    private function pack(spvc_compiler $compiler, int $backend, ShaderSource $source, array $packed, array &$bindings): bool
    {
        $results = (spvc_compiler_create_shader_resources($compiler, $resources) === SPVC_SUCCESS);
        $model = ExecutionModel::of($source->stage)->value;

        foreach ($results ? $packed : [] as $type => $sets) {
            $results = $results && (spvc_resources_get_resource_list_for_type($resources, $type, $list, $count) === SPVC_SUCCESS);
            $list = $list ?? [];
            usort($list, fn (spvc_reflected_resource $a, spvc_reflected_resource $b) => $this->decoration($compiler, $a, Decoration::BINDING)
                <=> $this->decoration($compiler, $b, Decoration::BINDING));

            foreach ($results ? $list : [] as $rank => $resource) {
                $binding = $this->decoration($compiler, $resource, Decoration::BINDING);
                $bindings[$binding] = $resource->name;

                if ($backend === SPVC_BACKEND_MSL) {
                    $remap = new spvc_msl_resource_binding();
                    spvc_msl_resource_binding_init($remap);
                    $remap->stage = $model;
                    $remap->desc_set = $this->decoration($compiler, $resource, Decoration::DESCRIPTOR_SET);
                    $remap->binding = $binding;
                    $remap->msl_buffer = $rank;
                    $remap->msl_texture = $rank;
                    $remap->msl_sampler = $rank;
                    $results = (spvc_compiler_msl_add_resource_binding($compiler, $remap) === SPVC_SUCCESS);
                } else {
                    spvc_compiler_set_decoration($compiler, $resource->id, Decoration::DESCRIPTOR_SET->value, $sets[$source->stage->value] ?? 0);
                    spvc_compiler_set_decoration($compiler, $resource->id, Decoration::BINDING->value, $rank);
                }
            }
        }

        ksort($bindings);

        return $results;
    }

    private function decoration(spvc_compiler $compiler, spvc_reflected_resource $resource, Decoration $decoration): int
    {
        return spvc_compiler_get_decoration($compiler, $resource->id, $decoration->value);
    }

    /**
     * Sets the target's options over the library's defaults: a bool as a bool, anything else as an
     * unsigned int.
     *
     * @param array<int, bool|int> $options
     */
    private function configure(spvc_compiler $compiler, array $options): bool
    {
        $results = (spvc_compiler_create_compiler_options($compiler, $set) === SPVC_SUCCESS);

        foreach ($options as $option => $value) {
            $results = $results && (is_bool($value)
                ? (spvc_compiler_options_set_bool($set, $option, (int) $value) === SPVC_SUCCESS)
                : (spvc_compiler_options_set_uint($set, $option, (int) $value) === SPVC_SUCCESS));
        }

        return $results && (spvc_compiler_install_compiler_options($compiler, $set) === SPVC_SUCCESS);
    }

    /**
     * What SPIRV-Cross's command line does for GLSL that is not Vulkan's: a module's separate images
     * and samplers are joined into the combined samplers GLSL has, each named for the two it joins,
     * and an image read with no sampler is given one.
     */
    private function combine(spvc_compiler $compiler): bool
    {
        $results = (spvc_compiler_build_dummy_sampler_for_combined_images($compiler, $sampler) === SPVC_SUCCESS);

        if ($results && !is_null($sampler) && ($sampler !== 0)) {
            spvc_compiler_set_decoration($compiler, $sampler, Decoration::DESCRIPTOR_SET->value, 0);
            spvc_compiler_set_decoration($compiler, $sampler, Decoration::BINDING->value, 0);
        }

        $results = $results
            && (spvc_compiler_build_combined_image_samplers($compiler) === SPVC_SUCCESS)
            && (spvc_compiler_get_combined_image_samplers($compiler, $joined, $count) === SPVC_SUCCESS);

        foreach ($results ? ($joined ?? []) : [] as $remap) {
            spvc_compiler_set_name(
                $compiler,
                $remap->combined_id,
                'SPIRV_Cross_Combined'.spvc_compiler_get_name($compiler, $remap->image_id).spvc_compiler_get_name($compiler, $remap->sampler_id),
            );
        }

        return $results;
    }

    /**
     * The name GLSL knows each binding by, for a painter whose dialect has no binding qualifier: a
     * uniform block's name, a sampler's, and a joined sampler's at its image's binding.
     *
     * @return array<int, string>
     */
    private function bindings(spvc_compiler $compiler): array
    {
        $results = [];

        if (spvc_compiler_create_shader_resources($compiler, $resources) !== SPVC_SUCCESS) {
            return $results;
        }

        foreach ([SPVC_RESOURCE_TYPE_UNIFORM_BUFFER, SPVC_RESOURCE_TYPE_SAMPLED_IMAGE] as $type) {
            if (spvc_resources_get_resource_list_for_type($resources, $type, $list, $count) === SPVC_SUCCESS) {
                foreach ($list ?? [] as $resource) {
                    $results[spvc_compiler_get_decoration($compiler, $resource->id, Decoration::BINDING->value)] = $resource->name;
                }
            }
        }

        if (spvc_compiler_get_combined_image_samplers($compiler, $joined, $count) === SPVC_SUCCESS) {
            foreach ($joined ?? [] as $remap) {
                $results[spvc_compiler_get_decoration($compiler, $remap->image_id, Decoration::BINDING->value)]
                    = spvc_compiler_get_name($compiler, $remap->combined_id);
            }
        }

        ksort($results);

        return $results;
    }

    private function open(): bool
    {
        if (is_null($this->context) && (spvc_context_create($context) === SPVC_SUCCESS)) {
            $this->context = $context;
        }

        if (is_null($this->context)) {
            $this->refusal = 'SPIRV-Cross could not make a context.';
        }

        return !is_null($this->context);
    }

    private function source(): string
    {
        return $this->config['source'] ?? 'spirv';
    }

    /**
     * @return array<string, array{backend?: int, options?: array<int, bool|int>}>
     */
    private function targets(): array
    {
        $packed = [
            SPVC_RESOURCE_TYPE_UNIFORM_BUFFER => ['vertex' => 1, 'fragment' => 3],
            SPVC_RESOURCE_TYPE_SAMPLED_IMAGE => ['vertex' => 0, 'fragment' => 2],
        ];

        return $this->config['targets'] ?? [
            'msl' => ['backend' => SPVC_BACKEND_MSL, 'options' => []],
            'glsl-410' => ['backend' => SPVC_BACKEND_GLSL, 'options' => [
                SPVC_COMPILER_OPTION_GLSL_VERSION => 410,
                SPVC_COMPILER_OPTION_GLSL_ES => false,
                SPVC_COMPILER_OPTION_FIXUP_DEPTH_CONVENTION => true,
            ]],
            'glsl-es-300' => ['backend' => SPVC_BACKEND_GLSL, 'options' => [
                SPVC_COMPILER_OPTION_GLSL_VERSION => 300,
                SPVC_COMPILER_OPTION_GLSL_ES => true,
                SPVC_COMPILER_OPTION_FIXUP_DEPTH_CONVENTION => true,
            ]],
            'msl-sdl' => ['backend' => SPVC_BACKEND_MSL, 'options' => [], 'packed' => $packed],
            'glsl-sdl' => ['backend' => SPVC_BACKEND_GLSL, 'options' => [
                SPVC_COMPILER_OPTION_GLSL_VERSION => 450,
                SPVC_COMPILER_OPTION_GLSL_ES => false,
                SPVC_COMPILER_OPTION_GLSL_VULKAN_SEMANTICS => true,
            ], 'packed' => $packed],
        ];
    }
}
