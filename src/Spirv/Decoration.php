<?php

namespace Jovian\Painting\SpirvCross\Spirv;

/**
 * SpvDecoration, from the SPIR-V registry's spirv.h: the two decorations that say where a resource is
 * bound.
 */
enum Decoration: int
{
    case BINDING = 33;
    case DESCRIPTOR_SET = 34;
}
