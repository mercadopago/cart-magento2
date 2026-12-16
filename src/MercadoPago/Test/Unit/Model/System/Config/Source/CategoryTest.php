<?php

namespace MercadoPago\Test\Unit\Model\System\Config\Source;

use Magento\Framework\App\Config\ScopeConfigInterface;
use MercadoPago\Core\Helper\Data;
use MercadoPago\Core\Model\System\Config\Source\Category;
use PHPUnit\Framework\TestCase;

class CategoryTest extends TestCase
{
    public function testCategoryOptionsKeepIdsLabelsAndOthersFirstWithoutCredentials()
    {
        $scopeConfig = $this->createMock(ScopeConfigInterface::class);
        $scopeConfig->expects($this->never())->method('getValue');
        $helper = $this->createMock(Data::class);
        $helper->expects($this->once())->method('log')
            ->with('Category:: Displayed', 'mercadopago', $this->isType('array'));

        $options = (new Category($scopeConfig, $helper))->toOptionArray();
        $expected = [
            'others' => 'Other categories',
            'art' => 'Collectibles & Art',
            'baby' => 'Toys for Baby, Stroller, Stroller Accessories, Car Safety Seats',
            'coupons' => 'Coupons',
            'donations' => 'Donations',
            'computing' => 'Computers & Tablets',
            'cameras' => 'Cameras & Photography',
            'video_games' => 'Video Games & Consoles',
            'television' => 'LCD, LED, Smart TV, Plasmas, TVs',
            'car_electronics' => 'Car Audio, Car Alarm Systems & Security, Car DVRs, Car Video Players, Car PC',
            'electronics' => 'Audio & Surveillance, Video & GPS, Others',
            'automotive' => 'Parts & Accessories',
            'entertainment' => 'Music, Movies & Series, Books, Magazines & Comics, Board Games & Toys',
            'fashion' => "Men's, Women's, Kids & baby, Handbags & Accessories, Health & Beauty, Shoes, Jewelry & Watches",
            'games' => 'Online Games & Credits',
            'home' => 'Home appliances. Home & Garden',
            'musical' => 'Instruments & Gear',
            'phones' => 'Cell Phones & Accessories',
            'services' => 'General services',
            'learnings' => 'Trainings, Conferences, Workshops',
            'tickets' => 'Tickets for Concerts, Sports, Arts, Theater, Family, Excursions tickets, Events & more',
            'travels' => 'Plane tickets, Hotel vouchers, Travel vouchers',
            'virtual_goods' => 'E-books, Music Files, Software, Digital Images, PDF Files and any item'
                . ' which can be electronically stored in a file, Mobile Recharge, DTH Recharge'
                . ' and any Online Recharge',
        ];

        $this->assertCount(23, $options);
        $this->assertSame(array_keys($expected), array_column($options, 'value'));
        $this->assertSame(array_values($expected), array_map('strval', array_column($options, 'label')));
    }
}
