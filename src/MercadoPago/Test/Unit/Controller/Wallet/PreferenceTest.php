<?php

namespace MercadoPago\Test\Unit\Controller\Wallet;

use Magento\Framework\App\Action\Context;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use MercadoPago\Core\Controller\Wallet\Preference;
use MercadoPago\Core\Model\Preference\Wallet;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

class PreferenceTest extends TestCase
{
    /**
     * @var Preference
     */
    private $controller;

    /**
     * @var MockObject
     */
    private $walletMock;

    /**
     * @var MockObject
     */
    private $jsonMock;

    protected function setUp(): void
    {
        $this->jsonMock = $this->getMockBuilder(Json::class)
            ->disableOriginalConstructor()
            ->setMethods(['setData', 'setHttpResponseCode'])
            ->getMock();
        $this->jsonMock->method('setData')->willReturnSelf();
        $this->jsonMock->method('setHttpResponseCode')->willReturnSelf();

        $jsonFactoryMock = $this->getMockBuilder(JsonFactory::class)
            ->disableOriginalConstructor()
            ->setMethods(['create'])
            ->getMock();
        $jsonFactoryMock->method('create')->willReturn($this->jsonMock);

        $this->walletMock = $this->getMockBuilder(Wallet::class)
            ->disableOriginalConstructor()
            ->setMethods(['isWalletButtonEnabled', 'makePreference'])
            ->getMock();

        $this->controller = new Preference($this->createMock(Context::class), $jsonFactoryMock, $this->walletMock);
    }

    public function testExecuteReturnsForbiddenWhenWalletButtonIsDisabled()
    {
        $this->walletMock->method('isWalletButtonEnabled')->willReturn(false);
        $this->walletMock->expects($this->never())->method('makePreference');
        $this->jsonMock->expects($this->once())->method('setHttpResponseCode')->with(403);

        $this->assertSame($this->jsonMock, $this->controller->execute());
    }

    public function testExecuteCreatesPreferenceWhenWalletButtonIsEnabled()
    {
        $this->walletMock->method('isWalletButtonEnabled')->willReturn(true);
        $this->walletMock->expects($this->once())->method('makePreference')
            ->willReturn(['status' => 201, 'response' => ['id' => 'pref-1']]);
        $this->jsonMock->expects($this->never())->method('setHttpResponseCode');
        $this->jsonMock->expects($this->once())->method('setData')
            ->with(['status' => 201, 'preference' => ['id' => 'pref-1']]);

        $this->controller->execute();
    }
}
