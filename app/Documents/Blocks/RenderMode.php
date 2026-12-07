<?php

namespace App\Documents\Blocks;

/**
 * Preview: fields to fill in are highlighted. Final: the document is rendered as it is sent out.
 */
enum RenderMode
{
    case Preview;
    case Final;
}
