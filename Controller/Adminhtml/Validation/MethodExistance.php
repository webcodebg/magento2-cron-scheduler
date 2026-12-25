<?php
/*
 * @package      Webcode_CronScheduler
 *
 * @author       Kostadin Bashev (bashev@webcode.bg)
 * @copyright Copyright © 2020–2026 Webcode (https://webcode.bg/)
 * @license   https://opensource.org/licenses/OSL-3.0 Open Software License 3.0 (OSL-3.0)
 */

namespace Webcode\CronScheduler\Controller\Adminhtml\Validation;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Request\Http as HttpRequest;
use Magento\Framework\App\ResponseInterface;
use Magento\Framework\Controller\ResultFactory;
use Magento\Framework\Controller\ResultInterface;
use Webcode\CronScheduler\Model\JobCallbackPolicy;

class MethodExistance extends Action
{
    public const ADMIN_RESOURCE = 'Webcode_CronScheduler::job_addnewjob';

    /**
     * Class constructor
     *
     * @param Context $context
     * @param JobCallbackPolicy $callbackPolicy
     */
    public function __construct(
        Context $context,
        private readonly JobCallbackPolicy $callbackPolicy
    ) {
        parent::__construct($context);
    }

    /**
     * Execute action
     *
     * @return ResponseInterface|ResultInterface
     */
    public function execute()
    {
        $request = $this->getRequest();
        if ($request instanceof HttpRequest && $request->isXmlHttpRequest()) {
            $data = $request->getPostValue();
            $classpath = trim((string) ($data['classpath'] ?? ''));
            $methodname = trim((string) ($data['methodname'] ?? ''));
            $resultJson = $this->resultFactory->create(ResultFactory::TYPE_JSON);
            $result = false;

            if (!empty($classpath)) {
                // Same answer as Save, so the form refuses what the save would refuse.
                $result = $this->callbackPolicy->isAllowed($classpath, $methodname);
            }

            return $resultJson->setData(['success' => $result]);
        }

        return $this->_redirect('*/*/listing');
    }
}
