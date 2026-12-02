<?php

namespace MercadoPago\Test\Unit\Controller\Wallet;

use Magento\Checkout\Model\Session;
use Magento\Framework\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Message\ManagerInterface;
use MercadoPago\Core\Controller\Wallet\Success;
use MercadoPago\Core\Model\Preference\Wallet;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class SuccessTest extends TestCase
{
    /**
     * @var Success
     */
    private $controller;

    /**
     * @var MockObject
     */
    private $walletMock;

    /**
     * @var MockObject
     */
    private $redirectMock;

    /**
     * @var MockObject
     */
    private $messageManagerMock;

    protected function setUp(): void
    {
        $requestMock = $this->getMockBuilder(RequestInterface::class)
            ->disableOriginalConstructor()
            ->getMock();
        $requestMock->method('getParam')->with('payment_id')->willReturn('123');

        $this->redirectMock = $this->getMockBuilder(Redirect::class)
            ->disableOriginalConstructor()
            ->setMethods(['setPath'])
            ->getMock();
        $this->redirectMock->method('setPath')->willReturnSelf();

        $redirectFactoryMock = $this->getMockBuilder(RedirectFactory::class)
            ->disableOriginalConstructor()
            ->setMethods(['create'])
            ->getMock();
        $redirectFactoryMock->method('create')->willReturn($this->redirectMock);

        $this->messageManagerMock = $this->getMockBuilder(ManagerInterface::class)
            ->disableOriginalConstructor()
            ->getMock();

        $contextMock = $this->getMockBuilder(Context::class)
            ->disableOriginalConstructor()
            ->getMock();
        $contextMock->method('getRequest')->willReturn($requestMock);
        $contextMock->method('getResultRedirectFactory')->willReturn($redirectFactoryMock);
        $contextMock->method('getMessageManager')->willReturn($this->messageManagerMock);

        $this->walletMock = $this->getMockBuilder(Wallet::class)
            ->disableOriginalConstructor()
            ->setMethods(['isWalletButtonEnabled', 'processSuccessRequest'])
            ->getMock();

        $this->controller = new Success(
            $contextMock,
            $this->createMock(JsonFactory::class),
            $this->walletMock,
            $this->createMock(Session::class)
        );
    }

    public function testExecuteRedirectsToCartWhenWalletButtonIsDisabled()
    {
        $this->walletMock->method('isWalletButtonEnabled')->willReturn(false);
        $this->walletMock->expects($this->never())->method('processSuccessRequest');
        $this->messageManagerMock->expects($this->never())->method('addExceptionMessage');
        $this->messageManagerMock->expects($this->once())->method('addErrorMessage')
            ->with($this->callback(function ($message) {
                return (string) $message === 'Mercado Pago Wallet is not available.';
            }));
        $this->redirectMock->expects($this->once())->method('setPath')->with('checkout/cart');

        $this->controller->execute();
    }

    public function testExecuteShowsNoticeWhenOrderIsLeftToNotification()
    {
        $this->walletMock->method('isWalletButtonEnabled')->willReturn(true);
        $this->walletMock->method('processSuccessRequest')->willReturn(Wallet::SUCCESS_LEFT_TO_NOTIFICATION);
        $this->messageManagerMock->expects($this->once())->method('addNoticeMessage');
        $this->messageManagerMock->expects($this->never())->method('addErrorMessage');
        $this->redirectMock->expects($this->once())->method('setPath')->with('checkout/cart');

        $this->controller->execute();
    }

    public function testExecuteAsksToContactStoreWhenPaymentDoesNotMatchQuote()
    {
        $this->walletMock->method('isWalletButtonEnabled')->willReturn(true);
        $this->walletMock->method('processSuccessRequest')->willReturn(Wallet::SUCCESS_PAYMENT_NOT_MATCHING_QUOTE);
        $this->messageManagerMock->expects($this->never())->method('addNoticeMessage');
        $this->messageManagerMock->expects($this->never())->method('addExceptionMessage');
        $this->messageManagerMock->expects($this->once())->method('addErrorMessage')
            ->with($this->callback(function ($message) {
                return (string) $message === 'We could not complete your order with this payment. Please contact the store.';
            }));
        $this->redirectMock->expects($this->once())->method('setPath')->with('checkout/cart');

        $this->controller->execute();
    }

    public function testExecuteRedirectsToSuccessPage()
    {
        $this->walletMock->method('isWalletButtonEnabled')->willReturn(true);
        $this->walletMock->method('processSuccessRequest')->willReturn(Wallet::SUCCESS_ORDER_PLACED);
        $this->messageManagerMock->expects($this->never())->method('addNoticeMessage');
        $this->messageManagerMock->expects($this->never())->method('addErrorMessage');
        $this->redirectMock->expects($this->once())->method('setPath')->with('checkout/onepage/success');

        $this->controller->execute();
    }
}
