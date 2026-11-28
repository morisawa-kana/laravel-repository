<?php

namespace Morisawa\Transformer;

use Morisawa\Contracts\Transformable;
use Morisawa\TransformerAbstract;

/**
 * Class ModelTransformer
 *
 * @author Morisawa Kana
 */
class ModelTransformer extends TransformerAbstract
{
    public function transform(Transformable $model)
    {
        return $model->transform();
    }
}
