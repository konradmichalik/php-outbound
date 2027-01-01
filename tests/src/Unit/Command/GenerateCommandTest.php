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

use KonradMichalik\Outbound\Command\GenerateCommand;
use KonradMichalik\Outbound\Tests\Support\RequiresOptionalPackages;
use PHPUnit\Framework\Attributes\{DataProvider, Test};
use PHPUnit\Framework\TestCase;
use SebastianBergmann\Diff\Differ;
use stdClass;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

use function bin2hex;
use function class_exists;
use function file_get_contents;
use function file_put_contents;
use function glob;
use function is_dir;
use function json_encode;
use function mkdir;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;

/**
 * GenerateCommandTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class GenerateCommandTest extends TestCase
{
    use RequiresOptionalPackages;

    private const string SPEC = __DIR__.'/../../Fixtures/Petstore/openapi.yaml';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/outbound-generate-'.bin2hex(random_bytes(6));
        mkdir($this->directory);
    }

    protected function tearDown(): void
    {
        foreach (['/out/Api/*', '/out/Dto/*', '/out/*', '/*'] as $pattern) {
            foreach (glob($this->directory.$pattern) ?: [] as $file) {
                is_dir($file) ? rmdir($file) : unlink($file);
            }
        }
        rmdir($this->directory);
    }

    #[Test]
    public function aSpecFileBecomesInterfacesAndDtos(): void
    {
        $this->requireYaml();
        $tester = new CommandTester(new GenerateCommand());

        $status = $tester->execute(['--spec' => self::SPEC, 'name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out']);

        self::assertSame(Command::SUCCESS, $status);
        self::assertFileExists($this->directory.'/out/Api/ShopApi.php');
    }

    #[Test]
    public function aTagWritesOnlyItsInterfaceAndTheTypesItReaches(): void
    {
        $this->requireYaml();
        $tester = new CommandTester(new GenerateCommand());

        $status = $tester->execute(['--spec' => self::SPEC, 'name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out', '--tag' => ['store']]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertFileExists($this->directory.'/out/Api/StoreApi.php');
        self::assertFileExists($this->directory.'/out/Dto/Order.php');
        self::assertFileDoesNotExist($this->directory.'/out/Api/PetApi.php');
        self::assertFileDoesNotExist($this->directory.'/out/Dto/Pet.php');
    }

    #[Test]
    public function anUnknownTagFailsWithTheTagsOfTheSpecAndWritesNothing(): void
    {
        $this->requireYaml();
        $tester = new CommandTester(new GenerateCommand());

        $status = $tester->execute(['--spec' => self::SPEC, 'name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out', '--tag' => ['pet', 'cats']]);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('Unknown tag "cats". The spec has the tags: pet, store, user.', $tester->getDisplay());
        self::assertDirectoryDoesNotExist($this->directory.'/out');
    }

    #[Test]
    public function anEmptyTagIsRefused(): void
    {
        $this->requireYaml();
        $tester = new CommandTester(new GenerateCommand());

        $status = $tester->execute(['--spec' => self::SPEC, 'name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out', '--tag' => ['pet', ' ']]);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('--tag needs a tag name.', $tester->getDisplay());
        self::assertDirectoryDoesNotExist($this->directory.'/out');
    }

    #[Test]
    public function diffFindsNothingRightAfterGenerating(): void
    {
        $this->requireYaml();
        $this->requireDiffer();
        $input = ['--spec' => self::SPEC, 'name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out'];
        $tester = new CommandTester(new GenerateCommand());
        $tester->execute($input);

        $status = $tester->execute([...$input, '--diff' => true]);

        self::assertSame(Command::SUCCESS, $status);
        self::assertMatchesRegularExpression('/0 changed, 0 new, \d+ identical\./', $tester->getDisplay());
        self::assertStringNotContainsString('written', $tester->getDisplay());
    }

    #[Test]
    public function diffShowsWhatAnEditedFileWouldChangeAndKeepsTheEdit(): void
    {
        $this->requireYaml();
        $this->requireDiffer();
        $input = ['--spec' => self::SPEC, 'name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out'];
        $tester = new CommandTester(new GenerateCommand());
        $tester->execute($input);
        $file = $this->directory.'/out/Api/ShopApi.php';
        file_put_contents($file, "<?php\n// edited by hand\n");

        $status = $tester->execute([...$input, '--diff' => true]);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('changed '.$file, $tester->getDisplay());
        self::assertStringContainsString('-// edited by hand', $tester->getDisplay());
        self::assertSame("<?php\n// edited by hand\n", file_get_contents($file));
    }

    #[Test]
    public function diffWithoutThePackageEndsWithAMessageAndWritesNothing(): void
    {
        if (class_exists(Differ::class)) {
            self::markTestSkipped('sebastian/diff is installed.');
        }
        file_put_contents($this->directory.'/openapi.json', json_encode(['openapi' => '3.0.3', 'info' => ['title' => 'T', 'version' => '1'], 'paths' => new stdClass()], \JSON_THROW_ON_ERROR));
        $tester = new CommandTester(new GenerateCommand());

        $status = $tester->execute(['--from' => $this->directory.'/openapi.json', '--name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out', '--diff' => true]);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('composer require sebastian/diff', $tester->getDisplay());
        self::assertDirectoryDoesNotExist($this->directory.'/out');
    }

    #[Test]
    public function diffCannotBeCombinedWithForce(): void
    {
        $tester = new CommandTester(new GenerateCommand());

        $status = $tester->execute(['--spec' => self::SPEC, 'name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out', '--diff' => true, '--force' => true]);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('--diff cannot be combined with --force.', $tester->getDisplay());
        self::assertDirectoryDoesNotExist($this->directory.'/out');
    }

    #[Test]
    public function aPrivateNetworkUrlNeedsTheOptIn(): void
    {
        $this->requireYaml();
        $tester = new CommandTester(new GenerateCommand());
        $input = ['--spec' => 'https://127.0.0.1:1/openapi.json', 'name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out'];

        self::assertSame(Command::INVALID, $tester->execute($input));
        self::assertStringContainsString('blocked', $tester->getDisplay());
        self::assertSame(Command::INVALID, $tester->execute([...$input, '--allow-private-network' => true]));
        self::assertStringContainsString('Cannot download', $tester->getDisplay());
        self::assertDirectoryDoesNotExist($this->directory.'/out');
    }

    #[Test]
    public function aRefIntoAnotherFileIsReadAndAnHttpsRefIsReported(): void
    {
        $this->requireYaml();
        file_put_contents($this->directory.'/defs.yaml', "schemas:\n  Tag:\n    type: object\n    required: [name]\n    properties:\n      name:\n        type: string\n");
        $spec = ['openapi' => '3.0.3', 'info' => ['title' => 'T', 'version' => '1'], 'servers' => [['url' => 'https://t.example.com']], 'paths' => ['/tags' => ['get' => ['operationId' => 'listTags', 'responses' => ['200' => ['description' => 'ok', 'content' => ['application/json' => ['schema' => ['$ref' => 'defs.yaml#/schemas/Tag']]]], '404' => ['$ref' => 'https://defs.example.com/r.yaml#/responses/NotFound']]]]]];
        file_put_contents($this->directory.'/openapi.yaml', json_encode($spec, \JSON_THROW_ON_ERROR));
        $tester = new CommandTester(new GenerateCommand());

        $tester->execute(['--spec' => $this->directory.'/openapi.yaml', 'name' => 'Tags', '--namespace' => 'Generated\\Tags', '--output' => $this->directory.'/out']);

        self::assertFileExists($this->directory.'/out/Dto/Tag.php');
        self::assertStringContainsString('1 $ref into other documents could not be read', $tester->getDisplay());
        self::assertStringContainsString('--resolve-refs', $tester->getDisplay());
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function unusableSources(): iterable
    {
        yield 'a plain http URL' => ['http://example.com/openapi.json', 'Only https URLs and files are supported.'];
        yield 'a file that does not exist' => ['/does/not/exist.yaml', 'Cannot read /does/not/exist.yaml'];
    }

    #[Test]
    #[DataProvider('unusableSources')]
    public function aSourceThatCannotBeLoadedExitsWithTwoAndWritesNothing(string $from, string $message): void
    {
        $tester = new CommandTester(new GenerateCommand());

        $status = $tester->execute(['--spec' => $from, 'name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out']);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString($message, $tester->getDisplay());
        self::assertDirectoryDoesNotExist($this->directory.'/out');
    }

    #[Test]
    public function aDocumentThatIsNoOpenApi3SpecIsRefused(): void
    {
        $this->requireYaml();
        $swagger = $this->directory.'/swagger.json';
        file_put_contents($swagger, '{"swagger":"2.0","paths":{}}');
        $tester = new CommandTester(new GenerateCommand());

        $status = $tester->execute(['--spec' => $swagger, 'name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out']);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('is not an OpenAPI 3 document.', $tester->getDisplay());
        self::assertDirectoryDoesNotExist($this->directory.'/out');
    }

    #[Test]
    public function existingFilesAreOnlyOverwrittenWithForce(): void
    {
        $this->requireYaml();
        $tester = new CommandTester(new GenerateCommand());
        $input = ['--spec' => self::SPEC, 'name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out'];

        self::assertSame(Command::SUCCESS, $tester->execute($input));
        self::assertSame(Command::FAILURE, $tester->execute($input));
        self::assertSame(Command::SUCCESS, $tester->execute([...$input, '--force' => true]));
    }

    #[Test]
    public function aLoadErrorIsPrintedAsAnErrorAndTheMessageIsNotParsedAsMarkup(): void
    {
        $tester = new CommandTester(new GenerateCommand());

        $tester->execute(['--spec' => '/does/not/<info>exist.yaml', 'name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out'], ['decorated' => true]);

        self::assertMatchesRegularExpression('/^\e\[37;41mCannot read \/does\/not\/<info>exist\.yaml.*\e\[39;49m$/m', $tester->getDisplay());
    }

    #[Test]
    public function theHelpMentionsTheUrlSource(): void
    {
        self::assertStringContainsString('https URL', (new GenerateCommand())->getHelp());
    }

    #[Test]
    public function theSourceInAnErrorNamesNoCredentialsOrQuery(): void
    {
        $tester = new CommandTester(new GenerateCommand());

        $tester->execute(['--spec' => 'https://user:secret@127.0.0.1:1/o.json?token=abc#frag', 'name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out']);

        self::assertStringNotContainsString('secret', $tester->getDisplay());
        self::assertStringNotContainsString('token=abc', $tester->getDisplay());
    }

    #[Test]
    public function theSpecIsRequired(): void
    {
        $tester = new CommandTester(new GenerateCommand());

        $status = $tester->execute(['name' => 'Shop', '--namespace' => 'Vendor\\Shop', '--output' => $this->directory.'/out']);

        self::assertSame(Command::INVALID, $status);
        self::assertStringContainsString('--spec is required.', $tester->getDisplay());
        self::assertDirectoryDoesNotExist($this->directory.'/out');
    }

    #[Test]
    public function theNameIsAnArgument(): void
    {
        $definition = (new GenerateCommand())->getDefinition();

        self::assertTrue($definition->getArgument('name')->isRequired());
    }
}
