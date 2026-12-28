<?php

/**
 * @package FalconMedia_AgenticCheckout
 * @author Henk Valk (henk@falconmedia.nl)
 * Copyright (c) Falcon Media (www.falconmedia.nl)
 */

declare(strict_types=1);

namespace FalconMedia\AgenticCheckout\Plugin\Sales;

use FalconMedia\AgenticCheckout\Model\Session\SessionRepository;
use FalconMedia\AgenticCheckout\Ui\Component\Listing\Column\AgenticClient\Options;
use Magento\Sales\Model\ResourceModel\Order\Grid\Collection;

/**
 * Adds the agentic checkout client to the admin order grid by reading the session table only.
 *
 * No join is used, so columns of other modules cannot become ambiguous and rows cannot be duplicated.
 */
class OrderGridAgenticClient
{
    public const FIELD = 'falconmedia_agentic_client_id';

    /**
     * Initializes dependencies.
     *
     * @param SessionRepository $sessions
     */
    public function __construct(private readonly SessionRepository $sessions)
    {
    }

    /**
     * Translates a filter on the virtual client column into a filter on the order id.
     *
     * @param Collection $subject
     * @param callable $proceed
     * @param mixed $field
     * @param mixed $condition
     * @return mixed
     */
    public function aroundAddFieldToFilter(
        Collection $subject,
        callable $proceed,
        mixed $field,
        mixed $condition = null
    ): mixed {
        if ($field !== self::FIELD) {
            return $proceed($field, $condition);
        }
        $values = $this->values($condition);
        $clientIds = in_array(Options::ANY, $values, true) ? null : array_map('intval', $values);
        $subject->getSelect()->where(
            'main_table.entity_id IN (?)',
            $this->sessions->selectOrderIds($clientIds)
        );

        return $subject;
    }

    /**
     * Sets the client id on the loaded rows, with one query per page.
     *
     * @param Collection $subject
     * @param array $result
     * @return array
     * @SuppressWarnings(PHPMD.UnusedFormalParameter)
     */
    public function afterGetItems(Collection $subject, array $result): array
    {
        $pending = [];
        foreach ($result as $item) {
            if (!$item->hasData(self::FIELD)) {
                $pending[(int)$item->getData('entity_id')] = $item;
            }
        }
        if ($pending === []) {
            return $result;
        }
        $clientIds = $this->sessions->getClientIdsByOrderIds(array_keys($pending));
        foreach ($pending as $orderId => $item) {
            $item->setData(self::FIELD, $clientIds[$orderId] ?? null);
        }

        return $result;
    }

    /**
     * Returns the filter values of a scalar, eq or in condition as strings.
     *
     * @param mixed $condition
     * @return string[]
     */
    private function values(mixed $condition): array
    {
        if (is_array($condition)) {
            $condition = $condition['eq'] ?? $condition['in'] ?? [];
        }

        return array_map('strval', (array)$condition);
    }
}
