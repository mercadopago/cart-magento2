<?php

namespace MercadoPago\Core\Controller\Wallet;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\Result\JsonFactory;
use MercadoPago\Core\Model\Preference\Wallet;

class Success extends AbstractAction
{
    /**
     * @var Session
     */
    protected $session;

    /**
     * Success constructor.
     * @param Context $context
     * @param JsonFactory $resultJsonFactory
     * @param Wallet $walletPreference
     * @param Session $session
     */
    public function __construct(
        Context $context,
        JsonFactory $resultJsonFactory,
        Wallet $walletPreference,
        Session $session
    ) {
        $this->session = $session;
        parent::__construct($context, $resultJsonFactory, $walletPreference);
    }

    /**
     * @inheritDoc
     */
    public function execute()
    {
        if (!$this->walletPreference->isWalletButtonEnabled()) {
            $this->messageManager->addErrorMessage(__('Mercado Pago Wallet is not available.'));

            return $this->resultRedirectFactory->create()->setPath('checkout/cart');
        }

        try {
            $paymentId = $this->getRequest()->getParam('payment_id', false);

            if (!$paymentId) {
                throw new \Exception(__('Sorry, we can\'t process the payment id not found'));
            }

            $result = $this->walletPreference->processSuccessRequest($paymentId, $this->session);

            if ($result === Wallet::SUCCESS_PAYMENT_NOT_MATCHING_QUOTE) {
                $this->messageManager->addErrorMessage(
                    __('We could not complete your order with this payment. Please contact the store.')
                );

                return $this->resultRedirectFactory->create()->setPath('checkout/cart');
            }

            if ($result !== Wallet::SUCCESS_ORDER_PLACED) {
                $this->messageManager->addNoticeMessage(
                    __('Your payment is being processed. You will receive an e-mail when your order is confirmed.')
                );

                return $this->resultRedirectFactory->create()->setPath('checkout/cart');
            }

            return $this->resultRedirectFactory->create()->setPath('checkout/onepage/success');
        } catch (\Throwable $exception) {
            $this->messageManager->addExceptionMessage(
                $exception,
                __('Sorry, we can\'t finish Mercado Pago Wallet Payment.')
            );

            return $this->resultRedirectFactory->create()->setPath('checkout/cart');
        }
    }
}
