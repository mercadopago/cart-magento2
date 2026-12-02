<?php

namespace MercadoPago\Test\Unit\Model\Notifications\Topics;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment as OrderPayment;
use MercadoPago\Core\Helper\Data;
use MercadoPago\Core\Model\Notifications\Topics\MerchantOrder;
use MercadoPago\Core\Model\Notifications\Topics\TopicsAbstract;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class MerchantOrderTest extends TestCase
{
    /**
     * @var MerchantOrder|MockObject
     */
    private $topic;

    /**
     * @var MockObject
     */
    private $orderMock;

    /**
     * @var int
     */
    private $paymentId = 0;

    /**
     * @var MockObject
     */
    private $dataHelperMock;

    protected function setUp(): void
    {
        $this->topic = $this->getMockBuilder(MerchantOrder::class)
            ->disableOriginalConstructor()
            ->setMethods([
                'checkStatusAlreadyUpdated',
                'updatePaymentInfo',
                'getMessage',
                'updateStatus',
                '_createInvoice',
                'getSiteId',
            ])
            ->getMock();
        $this->topic->method('checkStatusAlreadyUpdated')->willReturn(false);
        $this->topic->method('getMessage')->willReturn('message');
        $this->topic->method('getSiteId')->willReturn('MLB');

        $this->dataHelperMock = $this->getMockBuilder(Data::class)
            ->disableOriginalConstructor()
            ->setMethods(['setOrderSubtotals', 'log', 'logError'])
            ->getMock();
        $property = new \ReflectionProperty(TopicsAbstract::class, '_dataHelper');
        $property->setAccessible(true);
        $property->setValue($this->topic, $this->dataHelperMock);

        $orderPaymentMock = $this->getMockBuilder(OrderPayment::class)
            ->disableOriginalConstructor()
            ->setMethods(['getAdditionalInformation', 'setAdditionalInformation', 'save'])
            ->getMock();
        $orderPaymentMock->method('getAdditionalInformation')->willReturn([]);

        $this->orderMock = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->setMethods([
                'getGrandTotal',
                'getPayment',
                'getIncrementId',
                'addStatusHistoryComment',
                'save',
                'getState',
                'canCreditmemo',
                'setState',
                'addStatusToHistory',
            ])
            ->getMock();
        $this->orderMock->method('getPayment')->willReturn($orderPaymentMock);
    }

    /**
     * Topic running the real updateStatus(), to check the order status set by the notification
     *
     * @return MerchantOrder|MockObject
     */
    private function topicWithStatusUpdate()
    {
        $topic = $this->getMockBuilder(MerchantOrder::class)
            ->disableOriginalConstructor()
            ->setMethods([
                'checkStatusAlreadyUpdated',
                'updatePaymentInfo',
                'getMessage',
                '_createInvoice',
                'getSiteId',
                'getConfigStatus',
                '_getAssignedState',
            ])
            ->getMock();
        $topic->method('checkStatusAlreadyUpdated')->willReturn(false);
        $topic->method('getMessage')->willReturn('message');
        $topic->method('getSiteId')->willReturn('MLB');
        $topic->method('getConfigStatus')->willReturn('processing');
        $topic->method('_getAssignedState')->willReturnArgument(0);

        $scopeConfigMock = $this->getMockBuilder(ScopeConfigInterface::class)
            ->disableOriginalConstructor()
            ->getMock();
        $scopeConfigMock->method('getValue')->willReturn(null);
        $scopeConfigMock->method('isSetFlag')->willReturn(false);

        foreach (['_dataHelper' => $this->dataHelperMock, '_scopeConfig' => $scopeConfigMock] as $name => $value) {
            $property = new \ReflectionProperty(TopicsAbstract::class, $name);
            $property->setAccessible(true);
            $property->setValue($topic, $value);
        }

        $this->orderMock->method('getState')->willReturn(Order::STATE_NEW);

        return $topic;
    }

    /**
     * @param float $transactionAmount
     * @param float $shippingAmount
     * @param string $status
     * @param float|null $totalPaid defaults to transaction + shipping
     * @return array
     */
    private function payment($transactionAmount, $shippingAmount = 0, $status = 'approved', $totalPaid = null)
    {
        return [
            'id' => ++$this->paymentId,
            'status' => $status,
            'status_detail' => 'accredited',
            'coupon_amount' => 0,
            'transaction_amount' => $transactionAmount,
            'shipping_amount' => $shippingAmount,
            'transaction_details' => [
                'total_paid_amount' => $totalPaid !== null ? $totalPaid : $transactionAmount + $shippingAmount,
            ],
        ];
    }

    /**
     * Same shape MerchantOrder::getStatusFinal() returns
     *
     * @param array $payments
     * @return array
     */
    private function data(array $payments)
    {
        $totalApproved = 0;
        foreach ($payments as $payment) {
            if ($payment['status'] === 'approved') {
                $totalApproved += $payment['transaction_amount'];
            }
        }

        return [
            'payments' => $payments,
            'statusFinal' => [
                'key' => count($payments) - 1,
                'status' => 'approved',
                'final' => true,
                'totals' => ['totalApproved' => $totalApproved],
            ],
        ];
    }

    public function testUpdateOrderDoesNotInvoiceUnderpaidOrder()
    {
        $this->orderMock->method('getGrandTotal')->willReturn(100.00);
        $this->topic->expects($this->never())->method('_createInvoice');

        $this->topic->updateOrder($this->orderMock, $this->data([$this->payment(40.00)]));
    }

    public function testUpdateOrderCommentsAndLogsWhenInvoiceIsNotCreated()
    {
        $this->orderMock->method('getGrandTotal')->willReturn(100.00);
        $this->orderMock->expects($this->once())->method('addStatusHistoryComment')
            ->with($this->callback(function ($comment) {
                return (string) $comment === 'Invoice not created: paid amount 40 is lower than order total 100.';
            }));
        $this->orderMock->expects($this->once())->method('save');
        $this->dataHelperMock->expects($this->once())->method('logError');

        $this->topic->updateOrder($this->orderMock, $this->data([$this->payment(40.00)]));
    }

    public function testUpdateOrderDoesNotCommentWhenInvoiceIsCreated()
    {
        $this->orderMock->method('getGrandTotal')->willReturn(100.00);
        $this->orderMock->expects($this->never())->method('addStatusHistoryComment');
        $this->dataHelperMock->expects($this->never())->method('logError');

        $this->topic->updateOrder($this->orderMock, $this->data([$this->payment(100.00)]));
    }

    public function testUpdateOrderDoesNotCountInstallmentsInterest()
    {
        $this->orderMock->method('getGrandTotal')->willReturn(118.00);
        $this->topic->expects($this->never())->method('_createInvoice');

        $this->topic->updateOrder($this->orderMock, $this->data([$this->payment(100.00, 0, 'approved', 120.00)]));
    }

    public function testUpdateOrderInvoicesPaidOrderWithShipping()
    {
        $this->orderMock->method('getGrandTotal')->willReturn(120.00);
        $this->topic->expects($this->once())->method('_createInvoice');

        $this->topic->updateOrder($this->orderMock, $this->data([$this->payment(100.00, 20.00)]));
    }

    public function testUpdateOrderInvoicesPaidOrderWithInstallmentsInterest()
    {
        $this->orderMock->method('getGrandTotal')->willReturn(100.00);
        $this->topic->expects($this->once())->method('_createInvoice');

        $this->topic->updateOrder($this->orderMock, $this->data([$this->payment(100.00, 0, 'approved', 112.35)]));
    }

    public function testUpdateOrderInvoicesOrderPaidByTwoPaymentsWithShipping()
    {
        $this->orderMock->method('getGrandTotal')->willReturn(120.00);
        $this->topic->expects($this->once())->method('_createInvoice');

        $this->topic->updateOrder($this->orderMock, $this->data([
            $this->payment(60.00, 10.00),
            $this->payment(40.00, 10.00),
        ]));
    }

    public function testUpdateOrderDoesNotInvoiceOrderUnderpaidByTwoPayments()
    {
        $this->orderMock->method('getGrandTotal')->willReturn(150.00);
        $this->topic->expects($this->never())->method('_createInvoice');

        $this->topic->updateOrder($this->orderMock, $this->data([
            $this->payment(50.00, 0, 'rejected'),
            $this->payment(50.00),
            $this->payment(50.00),
        ]));
    }

    public function testUpdateOrderMarksAsFraudWhenOnlyInterestCoversTheOrderTotal()
    {
        $topic = $this->topicWithStatusUpdate();
        $this->orderMock->method('getGrandTotal')->willReturn(118.00);
        $this->orderMock->expects($this->once())->method('addStatusToHistory')->with('fraud');
        $topic->expects($this->never())->method('_createInvoice');

        $topic->updateOrder($this->orderMock, $this->data([$this->payment(100.00, 0, 'approved', 120.00)]));
    }

    public function testUpdateOrderKeepsStatusOfOrderPaidWithInstallmentsInterest()
    {
        $topic = $this->topicWithStatusUpdate();
        $this->orderMock->method('getGrandTotal')->willReturn(100.00);
        $this->orderMock->expects($this->once())->method('addStatusToHistory')->with('processing');
        $topic->expects($this->once())->method('_createInvoice');

        $topic->updateOrder($this->orderMock, $this->data([$this->payment(100.00, 0, 'approved', 112.35)]));
    }

    public function testUpdateOrderKeepsStatusOfOrderPaidByTwoPaymentsWithShipping()
    {
        $topic = $this->topicWithStatusUpdate();
        $this->orderMock->method('getGrandTotal')->willReturn(120.00);
        $this->orderMock->expects($this->once())->method('addStatusToHistory')->with('processing');
        $topic->expects($this->once())->method('_createInvoice');

        $topic->updateOrder($this->orderMock, $this->data([
            $this->payment(60.00, 10.00),
            $this->payment(40.00, 10.00),
        ]));
    }

    public function testUpdateOrderMarksAsFraudOrderUnderpaidByTwoPayments()
    {
        $topic = $this->topicWithStatusUpdate();
        $this->orderMock->method('getGrandTotal')->willReturn(150.00);
        $this->orderMock->expects($this->once())->method('addStatusToHistory')->with('fraud');
        $topic->expects($this->never())->method('_createInvoice');

        $topic->updateOrder($this->orderMock, $this->data([
            $this->payment(50.00, 0, 'rejected'),
            $this->payment(50.00),
            $this->payment(50.00),
        ]));
    }
}
