<?php

namespace Jovian\Painting\SpirvCross\Spirv;

use Surface\Contracts\Painting\Shading\ShaderStage;

/**
 * SpvExecutionModel, from the SPIR-V registry's spirv.h: the kind of stage an entry point is. SPIR-V's
 * own values cross to SPIRV-Cross as ints.
 */
enum ExecutionModel: int
{
    case VERTEX = 0;
    case FRAGMENT = 4;

    public static function of(ShaderStage $stage): self
    {
        return match ($stage) {
            ShaderStage::VERTEX => self::VERTEX,
            ShaderStage::FRAGMENT => self::FRAGMENT,
        };
    }
}
