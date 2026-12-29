<?php

return [
    // The provider a painting thread registers to compile with this driver where its painter runs.
    'provider' => Jovian\Painting\SpirvCross\Providers\SpirvCrossServiceProvider::class,

    // The name the application's shaders and other compilers know SPIR-V by.
    'source' => env('SPIRV_CROSS_SOURCE_LANGUAGE', 'spirv'),

    /*
     * The languages a module is written out in, by the names the application's painters know them
     * by. Each names SPIRV-Cross's backend and the compiler options that differ from the library's
     * own defaults: an SPVC_COMPILER_OPTION_* constant to a bool or an unsigned int.
     */
    'targets' => [
        // A binding's number is Metal's index, as topside hands each texture by binding.
        'msl' => [
            'backend' => SPVC_BACKEND_MSL,
            'options' => [
                SPVC_COMPILER_OPTION_MSL_ENABLE_DECORATION_BINDING => true,
            ],
        ],

        // GLSL 4.10 itself: no binding qualifier, which is GL_ARB_shading_language_420pack's and a
        // 4.1 context need not have. A painter binds by the names the answer carries. A portable
        // shader's depth runs from 0 to 1 and OpenGL's clip space from -1: the depth fix-up maps one onto the other.
        'glsl-410' => [
            'backend' => SPVC_BACKEND_GLSL,
            'options' => [
                SPVC_COMPILER_OPTION_GLSL_VERSION => 410,
                SPVC_COMPILER_OPTION_GLSL_ES => false,
                SPVC_COMPILER_OPTION_GLSL_ENABLE_420PACK_EXTENSION => false,
                SPVC_COMPILER_OPTION_FIXUP_DEPTH_CONVENTION => true,
            ],
        ],

        'glsl-es-300' => [
            'backend' => SPVC_BACKEND_GLSL,
            'options' => [
                SPVC_COMPILER_OPTION_GLSL_VERSION => 300,
                SPVC_COMPILER_OPTION_GLSL_ES => true,
                SPVC_COMPILER_OPTION_FIXUP_DEPTH_CONVENTION => true,
            ],
        ],

        /*
         * SDL's GPU API takes each kind of resource numbered from 0 (SDL_gpu.h, SDL_CreateGPUShader).
         * A packed kind is renumbered in the order of its bindings: Metal's indices for MSL, and for
         * GLSL the binding in the set given for the stage, which glslang then makes SPIR-V of.
         */
        'msl-sdl' => [
            'backend' => SPVC_BACKEND_MSL,
            'options' => [],
            'packed' => [
                SPVC_RESOURCE_TYPE_UNIFORM_BUFFER => ['vertex' => 1, 'fragment' => 3],
                SPVC_RESOURCE_TYPE_SAMPLED_IMAGE => ['vertex' => 0, 'fragment' => 2],
            ],
        ],

        'glsl-sdl' => [
            'backend' => SPVC_BACKEND_GLSL,
            'options' => [
                SPVC_COMPILER_OPTION_GLSL_VERSION => 450,
                SPVC_COMPILER_OPTION_GLSL_ES => false,
                SPVC_COMPILER_OPTION_GLSL_VULKAN_SEMANTICS => true,
            ],
            'packed' => [
                SPVC_RESOURCE_TYPE_UNIFORM_BUFFER => ['vertex' => 1, 'fragment' => 3],
                SPVC_RESOURCE_TYPE_SAMPLED_IMAGE => ['vertex' => 0, 'fragment' => 2],
            ],
        ],
    ],
];
