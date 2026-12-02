<?php

namespace MercadoPago\Test\Unit\Model\Notifications\Topics;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\DB\TransactionFactory;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\CreditmemoFactory;
use Magento\Sales\Model\Order\Email\Sender\InvoiceSender;
use Magento\Sales\Model\Order\Email\Sender\OrderCommentSender;
use Magento\Sales\Model\Order\Email\Sender\OrderSender;
use Magento\Sales\Model\Order\Payment as OrderPayment;
use Magento\Sales\Model\OrderFactory;
use Magento\Sales\Model\ResourceModel\Status\Collection as StatusFactory;
use Magento\Sales\Model\Service\InvoiceService;
use MercadoPago\Core\Helper\Data;
use MercadoPago\Core\Helper\Message\MessageInterface;
use MercadoPago\Core\Model\Core;
use MercadoPago\Core\Model\Notifications\Topics\Payment;
use MercadoPago\Core\Model\Transaction;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PaymentTest extends TestCase
{
    /**
     * @var Payment|MockObject
     */
    private $paymentTopic;

    /**
     * @var MockObject
     */
    private $orderMock;

    /**
     * @var string
     */
    private $siteId = 'mlb';

    protected function setUp(): void
    {
        $scopeConfigMock = $this->getMockBuilder(ScopeConfigInterface::class)
            ->disableOriginalConstructor()
            ->getMock();
        $scopeConfigMock->method('getValue')->willReturnCallback(function ($path) {
            return $path === 'payment/mercadopago/site_id' ? $this->siteId : null;
        });
        $scopeConfigMock->method('isSetFlag')->willReturn(false);

        $orderPaymentMock = $this->getMockBuilder(OrderPayment::class)
            ->disableOriginalConstructor()
            ->setMethods(['getAdditionalInformation', 'setAdditionalInformation'])
            ->getMock();
        $orderPaymentMock->method('getAdditionalInformation')->willReturn([]);

        $this->orderMock = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->setMethods([
                'getId',
                'getIncrementId',
                'getGrandTotal',
                'getState',
                'canCreditmemo',
                'getStatusHistoryCollection',
                'getPayment',
                'setState',
                'addStatusToHistory',
                'save',
                'hasInvoices',
                'canInvoice',
                'prepareInvoice',
                'loadByIncrementId',
            ])
            ->getMock();
        $this->orderMock->method('getId')->willReturn(1);
        $this->orderMock->method('getIncrementId')->willReturn('000000001');
        $this->orderMock->method('getState')->willReturn(Order::STATE_NEW);
        $this->orderMock->method('getStatusHistoryCollection')->willReturn([]);
        $this->orderMock->method('getPayment')->willReturn($orderPaymentMock);

        $orderFactoryMock = $this->getMockBuilder(OrderFactory::class)
            ->disableOriginalConstructor()
            ->setMethods(['create'])
            ->getMock();
        $orderFactoryMock->method('create')->willReturn($this->orderMock);
        $this->orderMock->method('loadByIncrementId')->willReturnSelf();

        $messageMock = $this->getMockBuilder(MessageInterface::class)
            ->disableOriginalConstructor()
            ->getMock();
        $messageMock->method('getMessage')->willReturn('Payment approved');

        $this->paymentTopic = $this->getMockBuilder(Payment::class)
            ->setConstructorArgs([
                $this->createMock(Data::class),
                $scopeConfigMock,
                $this->createMock(Core::class),
                $orderFactoryMock,
                $this->createMock(CreditmemoFactory::class),
                $messageMock,
                $this->createMock(StatusFactory::class),
                $this->createMock(OrderSender::class),
                $this->createMock(OrderCommentSender::class),
                $this->createMock(TransactionFactory::class),
                $this->createMock(InvoiceSender::class),
                $this->createMock(InvoiceService::class),
                $this->createMock(Transaction::class),
            ])
            ->setMethods(['createInvoice', 'addCardInCustomer', 'sendEmailCreateOrUpdate', '_getAssignedState'])
            ->getMock();
        $this->paymentTopic->method('_getAssignedState')->willReturn(Order::STATE_PROCESSING);
    }

    /**
     * @param float $transactionAmount
     * @param array $extra
     * @return array
     */
    private function getPaymentResponse($transactionAmount, array $extra = [])
    {
        return array_replace([
            'id' => 123,
            'status' => 'approved',
            'status_detail' => 'accredited',
            'external_reference' => '000000001',
            'coupon_amount' => 0,
            'transaction_amount' => $transactionAmount,
            'shipping_amount' => 0,
            'transaction_details' => ['total_paid_amount' => $transactionAmount],
        ], $extra);
    }

    public function testUpdateStatusDoesNotInvoiceUnderpaidOrder()
    {
        $this->orderMock->method('getGrandTotal')->willReturn(100.00);

        $this->paymentTopic->expects($this->never())->method('createInvoice');
        $this->orderMock->expects($this->once())->method('addStatusToHistory')->with('fraud');

        $result = $this->paymentTopic->updateStatusOrderByPayment($this->getPaymentResponse(10.00));

        $this->assertFalse($result['data']['created_invoice']);
        $this->assertEquals('fraud', $result['data']['new_order_status']);
    }

    public function testUpdateStatusInvoicesFullyPaidOrder()
    {
        $this->orderMock->method('getGrandTotal')->willReturn(100.00);

        $this->paymentTopic->expects($this->once())->method('createInvoice')->willReturn(true);

        $result = $this->paymentTopic->updateStatusOrderByPayment($this->getPaymentResponse(100.00));

        $this->assertTrue($result['data']['created_invoice']);
    }

    /**
     * @return array
     */
    public function underpaidProvider()
    {
        return [
            'installments interest covers the order total' => [
                'mlb', 118.00, 100.00, ['transaction_details' => ['total_paid_amount' => 120.00], 'installments' => 12],
            ],
            'coupon leaves the amount below the order total' => [
                'mlb', 100.00, 90.00, ['coupon_amount' => 10.00, 'transaction_details' => ['total_paid_amount' => 80.00]],
            ],
            'integer site one unit less' => ['mco', 8491.5, 8491, []],
        ];
    }

    /**
     * @dataProvider underpaidProvider
     * @param string $siteId
     * @param float $orderTotal
     * @param float $transactionAmount
     * @param array $extra
     */
    public function testUpdateStatusMarksUnderpaidOrderAsFraud($siteId, $orderTotal, $transactionAmount, array $extra)
    {
        $this->siteId = $siteId;
        $this->orderMock->method('getGrandTotal')->willReturn($orderTotal);

        $this->paymentTopic->expects($this->never())->method('createInvoice');
        $this->orderMock->expects($this->once())->method('addStatusToHistory')->with('fraud');

        $result = $this->paymentTopic->updateStatusOrderByPayment($this->getPaymentResponse($transactionAmount, $extra));

        $this->assertFalse($result['data']['created_invoice']);
        $this->assertEquals('fraud', $result['data']['new_order_status']);
    }

    /**
     * @return array
     */
    public function paidProvider()
    {
        return [
            'installments interest' => [
                'mlb', 100.00, 100.00, ['transaction_details' => ['total_paid_amount' => 112.35], 'installments' => 6],
            ],
            'shipping in shipping_amount' => [
                'mlb', 120.00, 100.00, ['shipping_amount' => 20.00, 'transaction_details' => ['total_paid_amount' => 120.00]],
            ],
            'coupon over the transaction amount' => [
                'mlb', 100.00, 100.00, ['coupon_amount' => 10.00, 'transaction_details' => ['total_paid_amount' => 90.00]],
            ],
            'integer site' => ['mco', 8491.5, 8492, []],
        ];
    }

    /**
     * @dataProvider paidProvider
     * @param string $siteId
     * @param float $orderTotal
     * @param float $transactionAmount
     * @param array $extra
     */
    public function testUpdateStatusInvoicesPaidOrder($siteId, $orderTotal, $transactionAmount, array $extra)
    {
        $this->siteId = $siteId;
        $this->orderMock->method('getGrandTotal')->willReturn($orderTotal);

        $this->paymentTopic->expects($this->once())->method('createInvoice')->willReturn(true);
        $this->orderMock->expects($this->once())->method('addStatusToHistory')
            ->with($this->logicalNot($this->equalTo('fraud')));

        $result = $this->paymentTopic->updateStatusOrderByPayment($this->getPaymentResponse($transactionAmount, $extra));

        $this->assertTrue($result['data']['created_invoice']);
    }

    public function testCreateInvoiceRespectsCanInvoice()
    {
        $topic = $this->getMockBuilder(Payment::class)
            ->disableOriginalConstructor()
            ->setMethods(null)
            ->getMock();

        $this->orderMock->method('hasInvoices')->willReturn(false);
        $this->orderMock->method('canInvoice')->willReturn(false);
        $this->orderMock->expects($this->never())->method('prepareInvoice');

        $this->assertFalse($topic->createInvoice($this->orderMock, 'message'));
    }
}
