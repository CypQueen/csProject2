<?php

namespace App\Support\Breadcrumbs;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Route as CurrentRoute;
use Illuminate\Support\Facades\Route;

class BreadcrumbResolver
{
    /**
     * Resolve the current named route into presentation-ready breadcrumb items.
     *
     * @return array<int, array{label: string, url: ?string}>
     */
    public function resolve(?CurrentRoute $route, ?string $currentTitle = null): array
    {
        $routeName = $route?->getName();

        $definitions = config('breadcrumbs', []);

        if (! $routeName || ! isset($definitions[$routeName]) || ($definitions[$routeName]['hidden'] ?? false)) {
            return [];
        }

        $chain = $this->routeChain($routeName);

        if (str_starts_with($routeName, 'admin.') || str_starts_with($routeName, 'seller.') || str_starts_with($routeName, 'customer.')) {
            $chain = array_values(array_filter($chain, fn (array $node): bool => $node['name'] !== 'home'));
        }

        // The homepage already identifies itself and does not need a breadcrumb.
        if (count($chain) < 2) {
            return [];
        }

        return collect($chain)->values()->map(function (array $node, int $index) use ($route, $currentTitle, $chain): array {
            $isCurrent = $index === count($chain) - 1;

            return [
                'label' => $isCurrent && filled($currentTitle)
                    ? trim($currentTitle)
                    : $this->label($node['definition'], $route),
                'url' => $isCurrent ? null : $this->url($node['name'], $route),
            ];
        })->all();
    }

    /** @return array<int, array{name: string, definition: array<string, string>}> */
    private function routeChain(string $routeName): array
    {
        $chain = [];
        $visited = [];

        while ($routeName && ! isset($visited[$routeName])) {
            $definition = config('breadcrumbs', [])[$routeName] ?? null;

            if (! is_array($definition)) {
                break;
            }

            $visited[$routeName] = true;
            array_unshift($chain, ['name' => $routeName, 'definition' => $definition]);
            $routeName = $definition['parent'] ?? '';
        }

        return $chain;
    }

    /** @param array<string, string> $definition */
    private function label(array $definition, CurrentRoute $route): string
    {
        if (isset($definition['parameter'])) {
            $value = $route->parameter($definition['parameter']);
            $title = $this->parameterTitle($value);

            if ($title !== null) {
                return isset($definition['suffix'])
                    ? $title.' · '.__($definition['suffix'])
                    : $title;
            }
        }

        return __($definition['label'] ?? 'messages.details');
    }

    private function parameterTitle(mixed $value): ?string
    {
        if (! $value instanceof Model) {
            return null;
        }

        if (method_exists($value, 'translated')) {
            $translated = $value->translated('name');

            if (filled($translated)) {
                return (string) $translated;
            }
        }

        foreach (['name', 'order_number', 'title'] as $attribute) {
            if (filled($value->getAttribute($attribute))) {
                return (string) $value->getAttribute($attribute);
            }
        }

        return null;
    }

    private function url(string $routeName, CurrentRoute $currentRoute): ?string
    {
        $target = Route::getRoutes()->getByName($routeName);

        if (! $target) {
            return null;
        }

        $parameters = collect($target->parameterNames())
            ->mapWithKeys(fn (string $name): array => [$name => $currentRoute->parameter($name)])
            ->filter(fn (mixed $value): bool => $value !== null)
            ->all();

        if (count($parameters) !== count($target->parameterNames())) {
            return null;
        }

        return route($routeName, $parameters);
    }
}
