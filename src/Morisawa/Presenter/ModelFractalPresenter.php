<?php

namespace Morisawa\Presenter;

use Morisawa\Transformer\ModelTransformer;

/**
 * Class ModelFractalPresenter
 *
 * @author Morisawa Kana
 */
class ModelFractalPresenter extends FractalPresenter
{
    /**
     * Transformer
     *
     * @return ModelTransformer
     */
    public function getTransformer()
    {
        return new ModelTransformer;
    }
}
