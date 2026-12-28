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

namespace KonradMichalik\Outbound\Tests\Unit\Command;

use InvalidArgumentException;
use KonradMichalik\Outbound\Command\MakeDtoCommand;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use ReflectionMethod;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

use function bin2hex;
use function count;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function is_dir;
use function mkdir;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;

/**
 * MakeDtoCommandTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class MakeDtoCommandTest extends TestCase
{
    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/outbound-make-dto-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (['/out/*', '/*'] as $pattern) {
            foreach (glob($this->directory.$pattern) ?: [] as $file) {
                is_dir($file) ? rmdir($file) : unlink($file);
            }
        }
        rmdir($this->directory);
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function invalidNames(): iterable
    {
        yield 'a path as class' => ['../Evil', 'Vendor\\Dto'];
        yield 'code as namespace' => ['ContactDto', "Vendor;\nsystem('id')"];
        yield 'a leading digit' => ['1Dto', 'Vendor\\Dto'];
        yield 'an empty namespace part' => ['ContactDto', 'Vendor\\\\Dto'];
    }

    #[Test]
    #[DataProvider('invalidNames')]
    public function aClassOrNamespaceThatIsNoPhpNameIsRejected(string $class, string $namespace): void
    {
        $sample = $this->directory.'/contact.json';
        file_put_contents($sample, '{"name":"Ada"}');
        $tester = new CommandTester(new MakeDtoCommand());

        self::assertSame(Command::INVALID, $tester->execute(['class' => $class, '--sample' => $sample, '--namespace' => $namespace, '--output' => $this->directory.'/out']));
        self::assertSame([], glob($this->directory.'/out/*') ?: []);
    }

    #[Test]
    public function aSampleResponseBecomesDtoClassesInTheGivenNamespace(): void
    {
        $sample = $this->directory.'/contact.json';
        file_put_contents($sample, '{"first_name":"Ada","age":36,"address":{"city":"London"},"tags":["a","b"]}');
        $tester = new CommandTester(new MakeDtoCommand());

        $status = $tester->execute([
            'class' => 'ContactDto',
            '--sample' => $sample,
            '--namespace' => 'Vendor\\Site\\Dto',
            '--output' => $this->directory.'/out',
            '--key-case' => 'camel',
        ]);

        self::assertSame(Command::SUCCESS, $status);
        $files = glob($this->directory.'/out/*.php') ?: [];
        self::assertGreaterThanOrEqual(2, count($files), 'The nested object gets a DTO of its own.');
        $root = (string) file_get_contents($this->directory.'/out/ContactDto.php');
        self::assertStringContainsString('namespace Vendor\\Site\\Dto;', $root);
        self::assertStringContainsString('$firstName', $root);
        self::assertStringNotContainsString('$first_name', $root);
        self::assertStringContainsString('list<string>', $root);
    }

    #[Test]
    public function withoutAKeyCaseTheKeysKeepTheirNames(): void
    {
        $sample = $this->directory.'/contact.json';
        file_put_contents($sample, '{"first_name":"Ada"}');

        (new CommandTester(new MakeDtoCommand()))->execute([
            'class' => 'ContactDto',
            '--sample' => $sample,
            '--namespace' => 'Vendor\\Site\\Dto',
            '--output' => $this->directory.'/out',
        ]);

        self::assertStringContainsString('$first_name', (string) file_get_contents($this->directory.'/out/ContactDto.php'));
    }

    #[Test]
    public function aSecondRunSkipsExistingFilesUnlessForced(): void
    {
        $sample = $this->directory.'/contact.json';
        file_put_contents($sample, '{"first_name":"Ada"}');
        $arguments = ['class' => 'ContactDto', '--sample' => $sample, '--namespace' => 'Vendor\\Site\\Dto', '--output' => $this->directory.'/out'];

        self::assertSame(Command::SUCCESS, (new CommandTester(new MakeDtoCommand()))->execute($arguments));
        self::assertSame(Command::FAILURE, (new CommandTester(new MakeDtoCommand()))->execute($arguments));
        self::assertSame(Command::SUCCESS, (new CommandTester(new MakeDtoCommand()))->execute($arguments + ['--force' => true]));
    }

    #[Test]
    public function aMissingOrInvalidSampleIsRejected(): void
    {
        $broken = $this->directory.'/broken.json';
        file_put_contents($broken, '{not json');

        foreach ([$this->directory.'/missing.json', $broken] as $from) {
            $tester = new CommandTester(new MakeDtoCommand());

            self::assertSame(Command::INVALID, $tester->execute(['class' => 'ContactDto', '--sample' => $from, '--output' => $this->directory.'/out']));
            self::assertStringContainsString('--sample must point to a readable JSON file.', $tester->getDisplay());
        }
    }

    #[Test]
    public function anUnknownKeyCaseIsRejectedWithTheAcceptedValues(): void
    {
        $sample = $this->directory.'/contact.json';
        file_put_contents($sample, '{"first_name":"Ada"}');
        $tester = new CommandTester(new MakeDtoCommand());

        $status = $tester->execute(['class' => 'ContactDto', '--sample' => $sample, '--output' => $this->directory.'/out', '--key-case' => 'snake']);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('--key-case must be one of: none, camel.', $tester->getDisplay());
        self::assertDirectoryDoesNotExist($this->directory.'/out');
    }

    #[Test]
    public function keyCaseNoneKeepsTheKeys(): void
    {
        $sample = $this->directory.'/contact.json';
        file_put_contents($sample, '{"first_name":"Ada"}');

        $status = (new CommandTester(new MakeDtoCommand()))->execute(['class' => 'ContactDto', '--sample' => $sample, '--namespace' => 'Vendor\\Site\\Dto', '--output' => $this->directory.'/out', '--key-case' => 'none']);

        self::assertSame(Command::SUCCESS, $status);
        self::assertStringContainsString('$first_name', (string) file_get_contents($this->directory.'/out/ContactDto.php'));
    }

    #[Test]
    public function anUnknownKeyCaseThrowsWithItsOwnExceptionCode(): void
    {
        $keyCase = new ReflectionMethod(MakeDtoCommand::class, 'keyCase');

        try {
            $keyCase->invoke(null, 'snake');
            self::fail('An unknown key case must be refused.');
        } catch (InvalidArgumentException $exception) {
            self::assertSame(1794700280, $exception->getCode());
            self::assertSame('--key-case must be one of: none, camel.', $exception->getMessage());
        }
    }

    #[Test]
    public function aDirectoryIsNoSample(): void
    {
        $tester = new CommandTester(new MakeDtoCommand());

        self::assertSame(Command::INVALID, $tester->execute(['class' => 'ContactDto', '--sample' => $this->directory, '--output' => $this->directory.'/out']));
        self::assertStringContainsString('--sample must point to a readable JSON file.', $tester->getDisplay());
    }
}
