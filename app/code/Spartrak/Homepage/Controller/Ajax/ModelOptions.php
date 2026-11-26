<?php
/**
 * Copyright © ElAssal for Trading & Supply. All rights reserved.
 */

declare(strict_types=1);

namespace Spartrak\Homepage\Controller\Ajax;

use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Spartrak\Homepage\Model\Cascade\ModelOptions as ModelOptionsProvider;

/**
 * Supplies the finder's Model (الموديل) options for the current selection.
 *
 *     GET /spartrak-homepage/ajax/modelOptions?brand=<optionId>
 *
 * The brand's linked models that have products (see Model\Cascade * ModelOptions). Without a brand, every model that has a visible product in
 * the store. A sibling of CascadeOptions rather than a
 * mode of it: that endpoint answers "children of this category", this one
 * answers "models under this selection", and folding the two behind one
 * parameter would make each harder to read and to cache.
 *
 * SAFETY: GET-only and read-only, so there is no CSRF surface. The input is
 * cast to int before they reach the query, which binds them, and the answer is
 * built only from enabled, visible products' public filter values — the same
 * information the PLP's own Model filter shows.
 */
class ModelOptions implements HttpGetActionInterface
{
    public function __construct(
        private readonly RequestInterface $request,
        private readonly JsonFactory $jsonFactory,
        private readonly ModelOptionsProvider $provider
    ) {
    }

    public function execute(): Json
    {
        $options = $this->provider->getOptions((int) $this->request->getParam('brand'));

        $result = $this->jsonFactory->create();

        // Same policy as CascadeOptions: nothing customer-specific, and short
        // enough that a catalog change surfaces the same day.
        $result->setHeader('Cache-Control', 'public, max-age=300', true);

        return $result->setData(['options' => $options]);
    }
}
