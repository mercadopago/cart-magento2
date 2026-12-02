<?php

namespace MercadoPago\Test\Unit\Controller\Wallet;

use Magento\Framework\App\Action\Context;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\Response\HttpInterface;
use Magento\Sales\Model\Order;
use MercadoPago\Core\Controller\Wallet\Notification;
use MercadoPago\Core\Model\Notifications\Notifications;
use MercadoPago\Core\Model\Notifications\Topics\MerchantOrder;
use MercadoPago\Core\Model\Preference\Wallet;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class NotificationTest extends TestCase
{
    /**
     * @var Notification
     */
    private $controller;

    /**
     * @var MockObject
     */
    private $walletMock;

    /**
     * @var MockObject
     */
    private $notificationsMock;

    /**
     * @var MockObject
     */
    private $topicMock;

    /**
     * @var MockObject
     */
    private $responseMock;

    protected function setUp(): void
    {
        $requestMock = $this->getMockBuilder(RequestInterface::class)
            ->disableOriginalConstructor()
            ->getMock();
        $requestMock->method('getParams')->willReturn([]);

        $this->responseMock = $this->getMockBuilder(HttpInterface::class)
            ->disableOriginalConstructor()
            ->getMock();

        $contextMock = $this->getMockBuilder(Context::class)
            ->disableOriginalConstructor()
            ->getMock();
        $contextMock->method('getRequest')->willReturn($requestMock);
        $contextMock->method('getResponse')->willReturn($this->responseMock);

        $this->walletMock = $this->getMockBuilder(Wallet::class)
            ->disableOriginalConstructor()
            ->setMethods(['processNotification'])
            ->getMock();

        $this->topicMock = $this->getMockBuilder(MerchantOrder::class)
            ->disableOriginalConstructor()
            ->setMethods(['getStatusFinal', 'validateRefunded', 'updateOrder'])
            ->getMock();

        $this->notificationsMock = $this->getMockBuilder(Notifications::class)
            ->disableOriginalConstructor()
            ->setMethods(['validateRequest', 'getTopicClass', 'getPaymentInformation'])
            ->getMock();
        $this->notificationsMock->method('validateRequest')->willReturn(['id' => 10, 'topic' => 'merchant_order']);
        $this->notificationsMock->method('getTopicClass')->willReturn($this->topicMock);

        $this->controller = new Notification($contextMock, $this->walletMock, $this->notificationsMock);
    }

    public function testExecutePassesPaymentsLoadedByTheNotificationToWallet()
    {
        $merchantOrder = ['external_reference' => '100', 'payments' => [['id' => 122], ['id' => 123]]];
        $payments      = [
            ['id' => 122, 'status' => 'approved', 'transaction_amount' => 60.00],
            ['id' => 123, 'status' => 'approved', 'transaction_amount' => 60.00],
        ];
        $this->notificationsMock->method('getPaymentInformation')->willReturn([
            'merchantOrder' => $merchantOrder,
            'payments'      => $payments,
            'shipmentData'  => [],
        ]);

        $orderMock = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->setMethods(['getStatus'])
            ->getMock();
        $orderMock->method('getStatus')->willReturn('pending');

        $this->walletMock->expects($this->once())
            ->method('processNotification')
            ->with($merchantOrder, $payments)
            ->willReturn($orderMock);
        $this->topicMock->method('getStatusFinal')->willReturn(['key' => 'approved']);
        $this->topicMock->method('validateRefunded')->willReturn(true);
        $this->topicMock->method('updateOrder')->willReturn(['code' => 200, 'text' => 'OK']);

        $this->responseMock->expects($this->once())->method('setHttpResponseCode')->with(200);

        $this->controller->execute();
    }
}
