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

namespace FastForward\EventDispatcher\Tests\ListenerProvider;

use ArgumentCountError;
use stdClass;
use ArrayObject;
use FastForward\EventDispatcher\Event\NamedEvent;
use FastForward\EventDispatcher\EventDispatcher;
use FastForward\EventDispatcher\Exception\InvalidArgumentException;
use FastForward\EventDispatcher\Listener\SubscriberRegistration;
use FastForward\EventDispatcher\ListenerProvider\EventSubscriberListenerProvider;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use PHPUnit\Framework\TestCase;
use Psr\EventDispatcher\ListenerProviderInterface;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;

/**
 * @internal
 */
#[CoversClass(EventSubscriberListenerProvider::class)]
#[CoversClass(SubscriberRegistration::class)]
#[UsesClass(NamedEvent::class)]
#[UsesClass(EventDispatcher::class)]
#[UsesClass(InvalidArgumentException::class)]
final class EventSubscriberListenerProviderTest extends TestCase
{
    /**
     * @return void
     */
    public function testGetListenersForEventWithoutSubscribersWillReturnEmptyIterator(): void
    {
        $event    = new stdClass();
        $provider = new EventSubscriberListenerProvider();

        self::assertCount(0, iterator_to_array($provider->getListenersForEvent($event)));
    }

    /**
     * @return void
     */
    public function testGetListenersForEventWillYieldListenersInPriorityOrder(): void
    {
        $event = new stdClass();

        $subscriber = new class implements EventSubscriberInterface {
            public static array $called = [];

            /**
             * @return array
             */
            public static function getSubscribedEvents(): array
            {
                return [
                    stdClass::class => [['onEventA', 10], ['onEventB', 20], ['onEventC', 5]],
                ];
            }

            /**
             * @param mixed $e
             *
             * @return void
             */
            public function onEventA($e): void
            {
                self::$called[] = 'A';
            }

            /**
             * @param mixed $e
             *
             * @return void
             */
            public function onEventB($e): void
            {
                self::$called[] = 'B';
            }

            /**
             * @param mixed $e
             *
             * @return void
             */
            public function onEventC($e): void
            {
                self::$called[] = 'C';
            }
        };

        $provider = new EventSubscriberListenerProvider($subscriber);

        foreach ($provider->getListenersForEvent($event) as $listener) {
            $listener($event);

            break;
        }

        for ($pass = 0; $pass < 2; ++$pass) {
            $subscriber::$called = [];
            foreach ($provider->getListenersForEvent($event) as $listener) {
                $listener($event);
            }

            self::assertSame(['B', 'A', 'C'], $subscriber::$called);
        }

        $dispatcher = new EventDispatcher($provider);
        foreach ([null, null, stdClass::class, 'custom.event'] as $name) {
            $subscriber::$called = [];
            $dispatcher->dispatch($event, $name);
            self::assertSame(['B', 'A', 'C'], $subscriber::$called);
        }

        $subscriber::$called = [];
        $dispatcher->dispatch(new NamedEvent($event));
        self::assertSame(['B', 'A', 'C'], $subscriber::$called);

        $delegate = static function (object $input) use ($provider): iterable {
            if (! $input instanceof NamedEvent) {
                return [];
            }

            return $provider->getListenersForEvent($input);
        };
        $namedOnly = self::createStub(ListenerProviderInterface::class);
        $namedOnly->method('getListenersForEvent')
            ->willReturnCallback($delegate);

        $subscriber::$called = [];
        (new EventDispatcher($namedOnly))->dispatch($event);
        self::assertSame(['B', 'A', 'C'], $subscriber::$called);
    }

    /**
     * @return void
     */
    public function testGetListenersForEventWillYieldListenersInSubscribersPriorityOrder(): void
    {
        $event = new stdClass();
        $calls = new ArrayObject();

        $subscriber1 = new readonly class ($calls) implements EventSubscriberInterface {
            /**
             * @param ArrayObject $calls
             */
            public function __construct(
                private ArrayObject $calls
            ) {}

            /**
             * @return array
             */
            public static function getSubscribedEvents(): array
            {
                return [
                    stdClass::class => ['onEventA', 10],
                ];
            }

            /**
             * @param mixed $e
             *
             * @return void
             */
            public function onEventA($e): void
            {
                $this->calls->append('A');
            }
        };

        $subscriber2 = new readonly class ($calls) implements EventSubscriberInterface {
            /**
             * @param ArrayObject $calls
             */
            public function __construct(
                private ArrayObject $calls
            ) {}

            /**
             * @return array
             */
            public static function getSubscribedEvents(): array
            {
                return [
                    stdClass::class => ['onEventB', 20],
                ];
            }

            /**
             * @param mixed $e
             *
             * @return void
             */
            public function onEventB($e): void
            {
                $this->calls->append('B');
            }
        };

        $provider  = new EventSubscriberListenerProvider($subscriber1, $subscriber2);
        $listeners = iterator_to_array($provider->getListenersForEvent($event));

        foreach ($listeners as $listener) {
            $listener($event);
        }

        self::assertSame(['B', 'A'], $calls->getArrayCopy());

        $this->expectException(ArgumentCountError::class);

        new EventSubscriberListenerProvider($subscriber1::class);
    }

    /**
     * @return void
     */
    public function testGetListenersForNamedEventResolvesByName(): void
    {
        $event = new stdClass();

        $subscriber = new class implements EventSubscriberInterface {
            public array $calls = [];

            /**
             * @return array
             */
            public static function getSubscribedEvents(): array
            {
                return [
                    'custom.event' => 'handle',
                ];
            }

            /**
             * @param mixed $e
             *
             * @return void
             */
            public function handle($e): void
            {
                $this->calls[] = $e;
            }
        };

        $provider   = new EventSubscriberListenerProvider($subscriber);
        $namedEvent = new NamedEvent($event, 'custom.event');

        $listeners = iterator_to_array($provider->getListenersForEvent($namedEvent));

        foreach ($listeners as $listener) {
            $listener($namedEvent);
        }

        self::assertSame([$event], $subscriber->calls);
        self::assertCount(1, iterator_to_array($provider->getListenersForEvent($namedEvent)));

        $subscriber->calls = [];
        (new EventDispatcher($provider))->dispatch($event, 'custom.event');
        self::assertSame([$event], $subscriber->calls);
    }

    /**
     * @return void
     */
    public function testSubscribeThrowsIfStringClassIsInvalid(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage(
            'Event subscriber "stdClass" must implement "Symfony\Component\EventDispatcher\EventSubscriberInterface"'
        );

        new EventSubscriberListenerProvider('stdClass');
    }

    /**
     * @return void
     */
    public function testSubscriberClassCreatesOneInstanceForAllHandlers(): void
    {
        $subscriber = new class implements EventSubscriberInterface {
            public static array $calls = [];
            public static bool $empty = false;

            /**
             * @return array
             */
            public static function getSubscribedEvents(): array
            {
                if (self::$empty) {
                    return [];
                }

                return [
                    stdClass::class => [['last', 1], ['first', 2]],
                ];
            }

            /**
             * @return void
             */
            public function first(): void
            {
                self::$calls[] = [__FUNCTION__, $this];
            }

            /**
             * @return void
             */
            public function last(): void
            {
                self::$calls[] = [__FUNCTION__, $this];
            }
        };

        $added = new EventSubscriberListenerProvider();
        $added->addSubscriber($subscriber::class);
        foreach ([$added, new EventSubscriberListenerProvider($subscriber::class)] as $provider) {
            $subscriber::$calls = [];
            $event = new stdClass();
            foreach ($provider->getListenersForEvent($event) as $listener) {
                $listener($event);
            }

            self::assertSame(['first', 'last'], array_column($subscriber::$calls, 0));
            self::assertSame($subscriber::$calls[0][1], $subscriber::$calls[1][1]);
        }

        $subscriber::$empty = true;
        $empty = new EventSubscriberListenerProvider($subscriber::class);
        self::assertCount(0, iterator_to_array($empty->getListenersForEvent(new stdClass())));
    }

    /**
     * @return void
     */
    public function testSubscriberCanUseSingleMethodStringSyntax(): void
    {
        $event = new stdClass();

        $subscriber = new class implements EventSubscriberInterface {
            public static bool $called = false;

            /**
             * @return array
             */
            public static function getSubscribedEvents(): array
            {
                return [
                    stdClass::class => 'onEvent',
                ];
            }

            /**
             * @param mixed $e
             *
             * @return void
             */
            public function onEvent($e): void
            {
                self::$called = true;
            }
        };

        $provider = new EventSubscriberListenerProvider($subscriber);

        $subscriber::$called = false;
        foreach ($provider->getListenersForEvent($event) as $listener) {
            $listener($event);
        }

        self::assertTrue($subscriber::$called);

        $captured = null;
        $capture = static function (object $input) use (&$captured): void {
            $captured = $input;
        };
        $wildcard = self::createStub(ListenerProviderInterface::class);
        $wildcard->method('getListenersForEvent')
            ->willReturn([$capture]);
        (new EventDispatcher($wildcard))->dispatch($event);
        self::assertInstanceOf(NamedEvent::class, $captured);

        $subscriber::$called = false;
        (new EventDispatcher($provider))->dispatch($captured);
        self::assertTrue($subscriber::$called);
    }
}
