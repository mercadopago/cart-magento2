<?php

namespace MercadoPago\Test\Unit\Model\Quote;

use Magento\Framework\Serialize\Serializer\Json;
use Magento\Quote\Api\Data\ShippingAssignmentInterface;
use Magento\Quote\Api\Data\ShippingInterface;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\Address\Total;
use MercadoPago\Core\Model\Quote\FinanceCost;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class FinanceCostTest extends TestCase
{
    /**
     * @var FinanceCost
     */
    private $financeCost;

    /**
     * @var MockObject
     */
    private $quoteMock;

    /**
     * @var Address
     */
    private $address;

    /**
     * @var MockObject
     */
    private $shippingAssignmentMock;

    /**
     * @var Total
     */
    private $total;

    protected function setUp(): void
    {
        $this->financeCost = new FinanceCost();

        $this->quoteMock = $this->getMockBuilder(Quote::class)
            ->disableOriginalConstructor()
            ->setMethods(['getId'])
            ->getMock();

        $this->address = $this->getMockBuilder(Address::class)
            ->disableOriginalConstructor()
            ->setMethods(['getAddressType'])
            ->getMock();
        $this->address->method('getAddressType')->willReturn(Address::TYPE_SHIPPING);

        $shippingMock = $this->getMockBuilder(ShippingInterface::class)
            ->disableOriginalConstructor()
            ->getMock();
        $shippingMock->method('getAddress')->willReturn($this->address);

        $this->shippingAssignmentMock = $this->getMockBuilder(ShippingAssignmentInterface::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->shippingAssignmentMock->method('getShipping')->willReturn($shippingMock);
        $this->shippingAssignmentMock->method('getItems')->willReturn([new \stdClass()]);

        $serializerMock = $this->getMockBuilder(Json::class)
            ->disableOriginalConstructor()
            ->getMock();
        $this->total = new Total([], $serializerMock);
    }

    /**
     * @return array
     */
    public function storedFinanceCostProvider()
    {
        return [
            'no stored value' => [null],
            'stored negative value' => [-50.0],
            'stored positive value' => [25.0],
        ];
    }

    /**
     * @dataProvider storedFinanceCostProvider
     * @param float|null $storedValue
     */
    public function testCollectAlwaysWritesZeroFinanceCost($storedValue)
    {
        $this->address->setFinanceCostAmount($storedValue);
        $this->address->setBaseFinanceCostAmount($storedValue);

        $this->financeCost->collect($this->quoteMock, $this->shippingAssignmentMock, $this->total);

        $this->assertSame(0, $this->address->getFinanceCostAmount());
        $this->assertSame(0, $this->address->getBaseFinanceCostAmount());
        $this->assertSame(0, $this->total->getTotalAmount('finance_cost'));
        $this->assertSame(0, $this->total->getBaseTotalAmount('finance_cost'));
        $this->assertSame(0, $this->total->getFinanceCostAmount());
    }

    public function testCollectDoesNotChangeOtherTotals()
    {
        $this->total->setTotalAmount('subtotal', 100);
        $this->total->setBaseTotalAmount('subtotal', 100);

        $this->financeCost->collect($this->quoteMock, $this->shippingAssignmentMock, $this->total);

        $this->assertEquals(100, array_sum($this->total->getAllTotalAmounts()));
        $this->assertEquals(100, array_sum($this->total->getAllBaseTotalAmounts()));
    }

    public function testFetchReturnsZeroSegment()
    {
        $this->financeCost->collect($this->quoteMock, $this->shippingAssignmentMock, $this->total);

        $result = $this->financeCost->fetch($this->quoteMock, $this->total);

        $this->assertEquals('finance_cost', $result['code']);
        $this->assertSame(0, $result['value']);
    }
}
