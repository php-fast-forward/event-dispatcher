<?php

declare(strict_types=1);

/**
 * This file is part of php-fast-forward/event-dispatcher.
 *
 * This source file is subject to the license bundled
 * with this source code in the file LICENSE.
 *
 * @copyright Copyright (c) 2025-2026 Felipe Sayão Lobato Abreu <github@mentordosnerds.com>
 * @license   https://opensource.org/licenses/MIT MIT License
 *
 * @see       https://github.com/php-fast-forward/event-dispatcher
 * @see       https://github.com/php-fast-forward
 * @see       https://datatracker.ietf.org/doc/html/rfc2119
 */

namespace FastForward\EventDispatcher\Listener;

use FastForward\EventDispatcher\Event\NamedEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * Give each subscriber registration a stable identity across listener lookups.
 *
 * @internal
 */
final readonly class SubscriberRegistration
{
    /**
     * Adapt one subscriber method to a PSR-14 listener.
     *
     * @param EventSubscriberInterface $subscriber subscriber instance
     * @param string $method method registered for this event
     */
    public function __construct(
        private EventSubscriberInterface $subscriber,
        private string $method
    ) {}

    /**
     * Deliver the original event object, even when matched by name.
     *
     * @param object $event dispatched event or named wrapper
     */
    public function __invoke(object $event): void
    {
        $this->subscriber->{$this->method}($event instanceof NamedEvent ? $event->getEvent() : $event);
    }
}
