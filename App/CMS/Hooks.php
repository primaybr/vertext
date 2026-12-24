<?php

declare(strict_types=1);

namespace App\CMS;

/**
 * Events between modules, so that one module can react to another without
 * either naming the other in code.
 *
 *   Hooks::dispatch('form.submitted', ['form_id' => $id]);
 *
 * module.json declares both sides; handlers are relative to the module's namespace
 * and receive (array $payload, string $event):
 *
 *   "events":    { "form.submitted": "Form Submitted" }
 *   "listeners": { "form.submitted": "Leads::fromForm", "*": "Log::everything" }
 *
 * "events" also makes them available for webhook subscriptions.
 *
 * Dispatch after the change is committed. Listeners run within the request, so
 * anything slow belongs in a job. A failing listener is logged and never
 * reaches the code that dispatched the event.
 */
final class Hooks
{
    /** @var array<string, list<callable>> */
    private static array $listeners = [];

    /** Listen from code for the rest of this request; modules normally use module.json. */
    public static function listen(string $event, callable $listener): void
    {
        self::$listeners[$event][] = $listener;
    }

    public static function dispatch(string $event, array $payload = []): void
    {
        foreach ([$event, '*'] as $key) {
            foreach (self::$listeners[$key] ?? [] as $listener) {
                self::call($event, $payload, static fn (): callable => $listener);
            }
            foreach (ModuleLoader::manifests() as $slug => $manifest) {
                foreach ((array) ($manifest['listeners'][$key] ?? []) as $spec) {
                    self::call($event, $payload, static fn (): callable => ModuleLoader::handler($slug, (string) $spec));
                }
            }
        }
    }

    /** @return array<string, string> Event name => label, of every enabled module */
    public static function events(): array
    {
        $events = [];
        foreach (ModuleLoader::manifests() as $manifest) {
            foreach ((array) ($manifest['events'] ?? []) as $event => $label) {
                $events[(string) $event] = (string) $label;
            }
        }
        ksort($events);

        return $events;
    }

    /** Drop the listeners added with listen(). */
    public static function reset(): void
    {
        self::$listeners = [];
    }

    private static function call(string $event, array $payload, \Closure $resolve): void
    {
        try {
            $resolve()($payload, $event);
        } catch (\Throwable $e) {
            error_log("Listener for {$event} failed: " . $e->getMessage());
        }
    }
}
