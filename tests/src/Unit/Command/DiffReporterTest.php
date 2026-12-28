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

use KonradMichalik\Outbound\Command\DiffReporter;
use KonradMichalik\Outbound\Exception\MissingPackage;
use KonradMichalik\Outbound\Tests\Support\RequiresOptionalPackages;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Output\BufferedOutput;

use function bin2hex;
use function file_get_contents;
use function file_put_contents;
use function is_dir;
use function is_file;
use function mkdir;
use function random_bytes;
use function rmdir;
use function sys_get_temp_dir;
use function unlink;

/**
 * DiffReporterTest.
 *
 * @author Konrad Michalik <hej@konradmichalik.dev>
 */
final class DiffReporterTest extends TestCase
{
    use RequiresOptionalPackages;

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir().'/outbound-diff-'.bin2hex(random_bytes(6));
    }

    protected function tearDown(): void
    {
        foreach (['Api/PetApi.php', 'Dto/Pet.php', 'Top.php'] as $file) {
            if (is_file($this->directory.'/'.$file)) {
                unlink($this->directory.'/'.$file);
            }
        }
        foreach (['Api', 'Dto', ''] as $directory) {
            if (is_dir($this->directory.'/'.$directory)) {
                rmdir($this->directory.'/'.$directory);
            }
        }
    }

    #[Test]
    public function controlCharactersInTheGeneratedCodeAreShownAsEscapes(): void
    {
        mkdir($this->directory);
        file_put_contents($this->directory.'/Top.php', "old\n");
        $output = new BufferedOutput();

        DiffReporter::report(['Top.php' => "new \e[2J\u{202E}\n"], $this->directory, $output, true);

        $display = $output->fetch();
        self::assertStringContainsString("-old\n+new \\x1B[2J\\u{202E}", $display);
        self::assertStringNotContainsString("\e", $display);
    }

    #[Test]
    public function withoutThePackageNothingIsComparedAndTheFixIsNamed(): void
    {
        mkdir($this->directory);
        file_put_contents($this->directory.'/Top.php', 'old');
        $output = new BufferedOutput();

        try {
            DiffReporter::report(['Top.php' => 'new'], $this->directory, $output, false);
            self::fail('No exception without sebastian/diff.');
        } catch (MissingPackage $exception) {
            self::assertSame(1794700291, $exception->getCode());
            self::assertStringContainsString('composer require sebastian/diff', $exception->getMessage());
            self::assertSame('', $output->fetch());
        }
    }

    #[Test]
    public function withoutAnOutputDirectoryNothingIsCompared(): void
    {
        $this->requireDiffer();
        $output = new BufferedOutput();

        self::assertSame(Command::INVALID, DiffReporter::report(['A.php' => 'x'], '', $output));
        self::assertStringContainsString('--output is required.', $output->fetch());
    }

    #[Test]
    public function identicalFilesAreOnlyCounted(): void
    {
        $this->requireDiffer();
        mkdir($this->directory);
        file_put_contents($this->directory.'/Top.php', "same\n");
        $output = new BufferedOutput();

        $status = DiffReporter::report(['Top.php' => "same\n"], $this->directory.'/', $output);

        self::assertSame(Command::SUCCESS, $status);
        self::assertSame("0 changed, 0 new, 1 identical.\n", $output->fetch());
    }

    #[Test]
    public function aChangedFileShowsAUnifiedDiffAndStaysAsItIs(): void
    {
        $this->requireDiffer();
        mkdir($this->directory);
        file_put_contents($this->directory.'/Top.php', "one\ntwo\nthree\n");
        $output = new BufferedOutput();

        $status = DiffReporter::report(['Top.php' => "one\n2\nthree\n"], $this->directory, $output);

        $text = $output->fetch();
        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('changed '.$this->directory.'/Top.php', $text);
        self::assertStringContainsString('--- '.$this->directory.'/Top.php', $text);
        self::assertStringContainsString('+++ '.$this->directory.'/Top.php (generated)', $text);
        self::assertStringContainsString("@@ -1,3 +1,3 @@\n one\n-two\n+2\n three\n1 changed, 0 new, 0 identical.\n", $text);
        self::assertSame("one\ntwo\nthree\n", file_get_contents($this->directory.'/Top.php'));
    }

    #[Test]
    public function aMissingFileIsNewAndNothingIsCreated(): void
    {
        $this->requireDiffer();
        $output = new BufferedOutput();

        $status = DiffReporter::report(['Api/PetApi.php' => "a\nb\n", 'Dto/Pet.php' => ''], $this->directory.'/', $output);

        $text = $output->fetch();
        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('new '.$this->directory.'/Api/PetApi.php (2 lines)', $text);
        self::assertStringContainsString('new '.$this->directory.'/Dto/Pet.php (0 lines)', $text);
        self::assertStringContainsString('0 changed, 2 new, 0 identical.', $text);
        self::assertDirectoryDoesNotExist($this->directory);
    }

    #[Test]
    public function aPathThatLooksLikeAFormatterTagIsPrintedAsItIs(): void
    {
        $this->requireDiffer();
        $output = new BufferedOutput();

        DiffReporter::report(['A.php' => 'x'], $this->directory.'/<info>x</>', $output);

        self::assertStringContainsString('new '.$this->directory.'/<info>x</>/A.php (1 line)', $output->fetch());
    }

    #[Test]
    public function changedAndNewFilesBothCountAsADifference(): void
    {
        $this->requireDiffer();
        mkdir($this->directory);
        file_put_contents($this->directory.'/Top.php', 'old');
        $output = new BufferedOutput();

        $status = DiffReporter::report(['Top.php' => 'new text', 'Api/PetApi.php' => 'x'], $this->directory, $output);

        self::assertSame(Command::FAILURE, $status);
        self::assertStringContainsString('1 changed, 1 new, 0 identical.', $output->fetch());
    }
}
