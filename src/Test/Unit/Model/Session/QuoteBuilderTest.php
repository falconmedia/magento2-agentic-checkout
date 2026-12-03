<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Test\Unit\Model\Session;

use FalconMedia\AgenticCheckout\Model\Config;
use FalconMedia\AgenticCheckout\Model\Session\QuoteBuilder;
use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Directory\Helper\Data as DirectoryHelper;
use Magento\Directory\Model\RegionFactory;
use FalconMedia\AgenticCheckout\Model\Api\ApiException;
use Magento\Framework\DataObject;
use Magento\Quote\Api\CartManagementInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\StoreManagerInterface;
use PHPUnit\Framework\TestCase;

class QuoteBuilderTest extends TestCase
{
    public function testSaveClearsTheMethodOfTheLoadedShippingAssignment(): void
    {
        $shipping = new DataObject(['method' => 'carrier_old']);
        $quote = $this->quote($this->extension($shipping), new DataObject(['shipping_method' => '']));

        $this->builder($quote)->save($quote);

        $this->assertNull($shipping->getMethod());
    }

    public function testSaveCopiesTheAddressMethodIntoTheAssignment(): void
    {
        $shipping = new DataObject(['method' => 'carrier_old']);
        $quote = $this->quote($this->extension($shipping), new DataObject(['shipping_method' => 'carrier_new']));

        $this->builder($quote)->save($quote);

        $this->assertSame('carrier_new', $shipping->getMethod());
    }

    public function testSaveWithoutExtensionAttributesStillSaves(): void
    {
        $quote = $this->quote(null, new DataObject());

        $this->builder($quote)->save($quote);

        $this->addToAssertionCount(1);
    }

    private function extension(DataObject $shipping): object
    {
        $assignment = new class ($shipping) {
            public function __construct(private readonly DataObject $shipping)
            {
            }

            public function getShipping(): DataObject
            {
                return $this->shipping;
            }
        };

        return new class ([$assignment]) {
            public function __construct(private readonly array $assignments)
            {
            }

            public function getShippingAssignments(): array
            {
                return $this->assignments;
            }
        };
    }

    public function testSaveKeepsTheAssignmentWhenTheMethodIsUnchanged(): void
    {
        $shipping = new DataObject(['method' => 'carrier_same']);
        $quote = $this->quote($this->extension($shipping), new DataObject(['shipping_method' => 'carrier_same']));

        $this->builder($quote)->save($quote);

        $this->assertSame('carrier_same', $shipping->getMethod());
    }

    public function testApplyRegionClearsStaleRegionIdWhenStateIsEmpty(): void
    {
        $address = new DataObject(['region_id' => 43, 'region' => 'New York']);

        $this->applyRegion($address, '', 'BE', false);

        $this->assertNull($address->getRegionId());
        $this->assertSame('', $address->getRegion());
    }

    public function testApplyRegionStripsTheCountryPrefix(): void
    {
        $address = new DataObject();
        $region = $this->region(12, 'Noord-Holland');
        $factory = $this->regionFactory(['NH' => $region]);

        $this->applyRegion($address, 'NL-NH', 'NL', true, $factory);

        $this->assertSame(12, $address->getRegionId());
        $this->assertSame('Noord-Holland', $address->getRegion());
    }

    public function testApplyRegionFallsBackToTheRegionName(): void
    {
        $address = new DataObject();
        $factory = $this->regionFactory([], ['Noord-Holland' => $this->region(12, 'Noord-Holland')]);

        $this->applyRegion($address, 'Noord-Holland', 'NL', true, $factory);

        $this->assertSame(12, $address->getRegionId());
    }

    public function testApplyRegionRejectsAnUnknownStateWhenTheCountryRequiresARegion(): void
    {
        try {
            $this->applyRegion(new DataObject(), 'Atlantis', 'US', true);
            $this->fail('A field error was expected.');
        } catch (ApiException $exception) {
            $this->assertSame('$.fulfillment_details.address.state', $exception->toBody()['param']);
            $this->assertSame('invalid', $exception->toBody()['code']);
        }
    }

    public function testApplyRegionRequiresAStateWhenTheCountryRequiresARegion(): void
    {
        try {
            $this->applyRegion(new DataObject(), '', 'US', true);
            $this->fail('A field error was expected.');
        } catch (ApiException $exception) {
            $this->assertSame('missing', $exception->toBody()['code']);
        }
    }

    public function testApplyRegionKeepsFreeTextWhenTheCountryNeedsNoRegion(): void
    {
        $address = new DataObject();

        $this->applyRegion($address, 'Brabant', 'BE', false);

        $this->assertNull($address->getRegionId());
        $this->assertSame('Brabant', $address->getRegion());
    }

    private function applyRegion(
        DataObject $address,
        string $state,
        string $country,
        bool $required,
        ?RegionFactory $factory = null
    ): void {
        $directory = $this->createMock(DirectoryHelper::class);
        $directory->method('isRegionRequired')->willReturn($required);
        $builder = $this->builder($this->createMock(Quote::class), 0, $factory ?? $this->regionFactory([]), $directory);
        $apply = new \ReflectionMethod($builder, 'applyRegion');
        $apply->setAccessible(true);
        $apply->invoke($builder, $address, $state, $country, '$.fulfillment_details.address.state');
    }

    private function region(int $id, string $name): object
    {
        return new class ($id, $name) {
            public function __construct(private readonly int $id, private readonly string $name)
            {
            }

            public function getId(): int
            {
                return $this->id;
            }

            public function getName(): string
            {
                return $this->name;
            }
        };
    }

    private function regionFactory(array $byCode, array $byName = []): RegionFactory
    {
        $factory = $this->getMockBuilder(RegionFactory::class)->disableOriginalConstructor()->getMock();
        $factory->method('create')->willReturnCallback(function () use ($byCode, $byName) {
            return new class ($byCode, $byName) {
                /**
                 * @var object|null
                 */
                private ?object $found = null;

                /**
                 * @var array
                 */
                private array $byCode;

                /**
                 * @var array
                 */
                private array $byName;

                public function __construct(array $byCode, array $byName)
                {
                    $this->byCode = $byCode;
                    $this->byName = $byName;
                }

                public function loadByCode(string $code, string $country): self
                {
                    $this->found = $this->byCode[$code] ?? null;

                    return $this;
                }

                public function loadByName(string $name, string $country): self
                {
                    $this->found = $this->byName[$name] ?? null;

                    return $this;
                }

                public function getId(): ?int
                {
                    return $this->found?->getId();
                }

                public function getName(): ?string
                {
                    return $this->found?->getName();
                }
            };
        });

        return $factory;
    }

    private function quote(?object $extension, DataObject $address): Quote
    {
        $quote = $this->createMock(Quote::class);
        $quote->method('getExtensionAttributes')->willReturn($extension);
        $quote->method('getShippingAddress')->willReturn($address);

        return $quote;
    }

    private function builder(
        Quote $expectedSave,
        int $saves = 1,
        ?RegionFactory $regionFactory = null,
        ?DirectoryHelper $directory = null
    ): QuoteBuilder {
        $repository = $this->createMock(CartRepositoryInterface::class);
        $repository->expects($saves ? $this->once() : $this->never())->method('save')->with($expectedSave);

        return new QuoteBuilder(
            $this->createMock(CartManagementInterface::class),
            $repository,
            $this->createMock(ProductRepositoryInterface::class),
            $regionFactory ?? $this->getMockBuilder(RegionFactory::class)->disableOriginalConstructor()->getMock(),
            $this->createMock(Config::class),
            $this->createMock(StoreManagerInterface::class),
            $directory ?? $this->createMock(DirectoryHelper::class)
        );
    }
}
