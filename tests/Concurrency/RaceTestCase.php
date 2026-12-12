<?php

namespace Tests\Concurrency;

use App\Domain\RuleViolation;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\DatabaseMigrations;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\BuildsLibrary;
use Tests\TestCase;
use Throwable;

/**
 * Runs the same action in several forked processes at the same instant, each
 * with its own database connection, against committed data. This is how two
 * desks really collide; a single-connection test cannot show it.
 */
abstract class RaceTestCase extends TestCase
{
    use BuildsLibrary, DatabaseMigrations;

    protected function setUp(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('The pcntl extension is needed to fork worker processes.');
        }
        parent::setUp();
        $this->setUpLibrary();
        // Children must see real time; travelTo() only affects this process's clock anyway.
        $this->travelBack();
    }

    /**
     * @param  list<Closure(): mixed>  $workers  each returns a short string describing its outcome
     * @return list<string> outcomes in worker order
     */
    protected function race(array $workers): array
    {
        DB::disconnect();
        $start = microtime(true) + 0.4;
        $files = [];
        $pids = [];

        foreach ($workers as $i => $work) {
            $files[$i] = tempnam(sys_get_temp_dir(), 'race');
            $pid = pcntl_fork();
            if ($pid === -1) {
                $this->fail('fork failed');
            }
            if ($pid === 0) {
                DB::purge();
                DB::connection()->getPdo();
                while (microtime(true) < $start) {
                    usleep(200);
                }
                try {
                    $outcome = (string) $work();
                } catch (RuleViolation $e) {
                    $outcome = 'refused:'.$e->reason;
                } catch (AuthorizationException) {
                    $outcome = 'denied';
                } catch (Throwable $e) {
                    $outcome = 'error:'.get_class($e).':'.$e->getMessage();
                }
                file_put_contents($files[$i], $outcome);
                // Leave without running PHPUnit's shutdown handlers in the child.
                posix_kill(posix_getpid(), SIGKILL);
            }
            $pids[] = $pid;
        }

        foreach ($pids as $pid) {
            pcntl_waitpid($pid, $status);
        }
        DB::purge();

        return array_map(function (string $file) {
            $outcome = (string) file_get_contents($file);
            unlink($file);

            return $outcome;
        }, $files);
    }

    /** @param  list<string>  $outcomes */
    protected function assertNoErrors(array $outcomes): void
    {
        foreach ($outcomes as $outcome) {
            $this->assertStringStartsNotWith('error:', $outcome, $outcome);
            $this->assertNotSame('', $outcome, 'a worker died without reporting');
        }
    }
}
