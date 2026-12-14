<?php

declare(strict_types=1);

/*
 * This file is part of the "php-outbound" Composer package.
 *
 * (c) 2026 Konrad Michalik <hej@konradmichalik.dev>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace KonradMichalik\Outbound\Tests\Unit\Contract;

use KonradMichalik\Outbound\Contract\{Finding, IgnoreFilter, IgnoreRule, IgnoredFinding, Severity};
use KonradMichalik\OutboundPetstore\Api\{PetApi, StoreApi, UserApi};
use KonradMichalik\OutboundPetstore\Dto\PetDto;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

use function array_map;

/**
 * IgnoreFilterTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class IgnoreFilterTest extends TestCase
{
    #[Test]
    public function aMethodRuleCoversOnlyThatMethodOfThatClass(): void
    {
        $result = IgnoreFilter::apply(
            [$this->finding('a', PetApi::class, 'PetApi::find'), $this->finding('a', PetApi::class, 'PetApi::list'), $this->finding('a', StoreApi::class, 'Other::find')],
            [$this->rule(PetApi::class, 'find')],
        );

        self::assertCount(1, $result['ignored']);
        self::assertSame('PetApi::find', $result['ignored'][0]->finding->symbol);
        self::assertSame('known', $result['ignored'][0]->reason);
        self::assertCount(2, $result['active']);
        self::assertSame([], $result['stale']);
    }

    #[Test]
    public function aClassRuleCoversEveryMemberAndOnlyTheListedCodes(): void
    {
        $findings = [$this->finding('a', PetApi::class, 'PetApi::find'), $this->finding('b', PetApi::class, 'PetApi::list')];

        $all = IgnoreFilter::apply($findings, [$this->rule(PetApi::class)]);
        $some = IgnoreFilter::apply($findings, [$this->rule(PetApi::class, null, ['b'])]);

        self::assertCount(2, $all['ignored']);
        self::assertSame(['b'], array_map(static fn (IgnoredFinding $i): string => $i->finding->code, $some['ignored']));
        self::assertSame(['a'], array_map(static fn (Finding $f): string => $f->code, $some['active']));
    }

    #[Test]
    public function everyCoveringRuleGivesItsReasonOnce(): void
    {
        $result = IgnoreFilter::apply(
            [$this->finding('a', PetApi::class, 'PetApi::find')],
            [$this->rule(PetApi::class, 'find', [], false, 'first'), $this->rule(PetApi::class, null, [], false, 'second'), $this->rule(PetApi::class, null, ['a'], false, 'second')],
        );

        self::assertSame('first; second', $result['ignored'][0]->reason);
    }

    #[Test]
    public function aPropertyRuleCoversThatPropertyOnly(): void
    {
        $result = IgnoreFilter::apply(
            [$this->finding('a', PetDto::class, 'PetDto::$id'), $this->finding('a', PetDto::class, 'PetDto::$name')],
            [$this->rule(PetDto::class, '$id')],
        );

        self::assertSame(['PetDto::$name'], array_map(static fn (Finding $f): ?string => $f->symbol, $result['active']));
    }

    #[Test]
    public function aFindingWithoutAClassNeedsTheConnectionRuleWithCodes(): void
    {
        $finding = new Finding(Severity::Info, 'new-operation', 'GET /x has no method');

        self::assertCount(1, IgnoreFilter::apply([$finding], [$this->rule(UserApi::class, null, ['new-operation'], true)])['ignored']);
        self::assertCount(1, IgnoreFilter::apply([$finding], [$this->rule(UserApi::class, null, [], true)])['active']);
        self::assertCount(1, IgnoreFilter::apply([$finding], [$this->rule(UserApi::class, null, ['new-operation'])])['active']);
    }

    #[Test]
    public function aRuleThatCoversNothingIsStale(): void
    {
        $result = IgnoreFilter::apply([], [$this->rule(PetApi::class, 'find', [], false, 'was fixed')]);

        self::assertCount(1, $result['stale']);
        self::assertSame('stale-ignore', $result['stale'][0]->code);
        self::assertSame(Severity::Warning, $result['stale'][0]->severity);
        self::assertSame('PetApi::find', $result['stale'][0]->symbol);
        self::assertSame('#[SpecIgnore] on PetApi::find covers no finding any more (reason: was fixed)', $result['stale'][0]->message);
    }

    #[Test]
    public function everyCodeThatMatchedNothingIsStaleOnItsOwn(): void
    {
        $result = IgnoreFilter::apply([$this->finding('a', PetApi::class, 'PetApi::find')], [$this->rule(PetApi::class, null, ['a', 'b', 'c'])]);

        self::assertCount(1, $result['stale']);
        self::assertSame('#[SpecIgnore] on PetApi ignores "b", "c", which no finding has any more (reason: known)', $result['stale'][0]->message);
        self::assertCount(1, $result['ignored']);
    }

    /**
     * @param class-string $class
     * @param list<string> $codes
     */
    private function rule(string $class, ?string $member = null, array $codes = [], bool $spec = false, string $reason = 'known'): IgnoreRule
    {
        return new IgnoreRule($class, $member, $codes, $reason, 'File.php', 3, $spec);
    }

    private function finding(string $code, string $class, string $symbol): Finding
    {
        return new Finding(Severity::Breaking, $code, 'm', $symbol, null, null, null, $class);
    }
}
