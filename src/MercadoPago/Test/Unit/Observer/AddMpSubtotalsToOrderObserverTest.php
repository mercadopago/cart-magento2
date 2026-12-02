<?php

namespace MercadoPago\Test\Unit\Observer;

use Magento\Framework\Event\Observer;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Payment;
use MercadoPago\Core\Observer\AddMpSubtotalsToOrderObserver;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class AddMpSubtotalsToOrderObserverTest extends TestCase
{
    /**
     * @var AddMpSubtotalsToOrderObserver
     */
    private $observer;

    protected function setUp(): void
    {
        $this->observer = new AddMpSubtotalsToOrderObserver();
    }

    /**
     * @param float|null $financeCost
     * @param float|null $baseFinanceCost
     * @param string $method
     * @return array [Observer, MockObject order]
     */
    private function buildEvent($financeCost, $baseFinanceCost, $method = 'mercadopago_custom')
    {
        $address = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->setMethods(['getFinanceCostAmount', 'getBaseFinanceCostAmount'])
            ->getMock();
        $address->method('getFinanceCostAmount')->willReturn($financeCost);
        $address->method('getBaseFinanceCostAmount')->willReturn($baseFinanceCost);

        $quote = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->setMethods(['getShippingAddress'])
            ->getMock();
        $quote->method('getShippingAddress')->willReturn($address);

        $payment = $this->getMockBuilder(Payment::class)
            ->disableOriginalConstructor()
            ->setMethods(['getMethod'])
            ->getMock();
        $payment->method('getMethod')->willReturn($method);

        $order = $this->getMockBuilder(Order::class)
            ->disableOriginalConstructor()
            ->setMethods(['getPayment', 'setFinanceCostAmount', 'setBaseFinanceCostAmount'])
            ->getMock();
        $order->method('getPayment')->willReturn($payment);

        return [new Observer(['order' => $order, 'quote' => $quote]), $order];
    }

    /**
     * @return array
     */
    public function nonPositiveFinanceCostProvider()
    {
        return [
            'negative' => [-50.0, -50.0],
            'negative base only' => [10.0, -10.0],
            'zero' => [0, 0],
            'null' => [null, null],
        ];
    }

    /**
     * @dataProvider nonPositiveFinanceCostProvider
     * @param float|null $financeCost
     * @param float|null $baseFinanceCost
     */
    public function testExecuteIgnoresNegativeOrEmptyFinanceCost($financeCost, $baseFinanceCost)
    {
        list($event, $order) = $this->buildEvent($financeCost, $baseFinanceCost);

        $order->expects($this->once())->method('setFinanceCostAmount')->with(0);
        $order->expects($this->once())->method('setBaseFinanceCostAmount')->with(0);

        $this->observer->execute($event);
    }

    public function testExecuteCopiesPositiveFinanceCost()
    {
        list($event, $order) = $this->buildEvent(12.5, 12.5);

        $order->expects($this->once())->method('setFinanceCostAmount')->with(12.5);
        $order->expects($this->once())->method('setBaseFinanceCostAmount')->with(12.5);

        $this->observer->execute($event);
    }

    public function testExecuteResetsFinanceCostForStandardMethod()
    {
        list($event, $order) = $this->buildEvent(12.5, 12.5, 'mercadopago_standard');

        $order->expects($this->exactly(2))->method('setFinanceCostAmount')
            ->withConsecutive([12.5], [0]);
        $order->expects($this->exactly(2))->method('setBaseFinanceCostAmount')
            ->withConsecutive([12.5], [0]);

        $this->observer->execute($event);
    }
}
