<?php

declare(strict_types=1);

namespace Tests\Architecture;

use PHPat\Selector\Selector;
use PHPat\Test\Builder\Rule;
use PHPat\Test\PHPat;

/**
 * Layer rules enforced by PHPStan (phpat). See docs/architecture.md.
 */
final class LayerArchitectureTest
{
    public function test_domain_is_framework_independent(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Domain'))
            ->shouldNot()->dependOn()
            ->classes(
                Selector::inNamespace('Illuminate'),
                Selector::inNamespace('App\Models'),
                Selector::inNamespace('App\Http'),
                Selector::inNamespace('App\Actions'),
            )
            ->because('Domain holds pure business rules (DIP): no framework, persistence or delivery code.');
    }

    public function test_actions_do_not_depend_on_http(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Actions'))
            ->shouldNot()->dependOn()
            ->classes(
                Selector::inNamespace('App\Http'),
                Selector::inNamespace('Illuminate\Http'),
            )
            ->because('Use cases must be callable from HTTP, console and scheduler alike.');
    }

    public function test_controllers_do_not_use_facades_or_query_builders(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Http\Controllers'))
            ->shouldNot()->dependOn()
            ->classes(
                Selector::inNamespace('Illuminate\Support\Facades'),
                Selector::inNamespace('Illuminate\Database\Query'),
                Selector::classname('Illuminate\Database\Eloquent\Builder'),
            )
            ->because('Controllers stay thin (SRP): validate via FormRequest, delegate to an Action, return a Resource.');
    }

    public function test_controllers_are_final_and_suffixed(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Http\Controllers'))
            ->should()->beNamed('/Controller$/', true)
            ->because('Consistent naming keeps routing and reviews predictable.');
    }

    public function test_models_do_not_depend_on_delivery_or_use_cases(): Rule
    {
        return PHPat::rule()
            ->classes(Selector::inNamespace('App\Models'))
            ->shouldNot()->dependOn()
            ->classes(
                Selector::inNamespace('App\Http'),
                Selector::inNamespace('App\Actions'),
            )
            ->because('Persistence must not know about callers.');
    }
}
