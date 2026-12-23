<?php

namespace App\Modules\Media;

use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;
use Throwable;

final class BoundedProbe
{
    /** @param list<string> $command */
    public static function read(array $command, int $limit = 65536, float $timeout = 8): string
    {
        $process = new Process($command);
        $process->setTimeout($timeout);
        $output = '';
        $bytes = 0;
        $overflow = false;
        try {
            $process->mustRun(function (string $type, string $chunk) use ($process, &$output, &$bytes, &$overflow, $limit): void {
                $bytes += strlen($chunk);
                $process->clearOutput();
                $process->clearErrorOutput();
                if ($overflow) {
                    return;
                }
                if ($bytes > $limit) {
                    $overflow = true;
                    throw new RuntimeException('media_probe_output_limit');
                }
                if ($type === Process::OUT) {
                    $output .= $chunk;
                }
            });

            return $output;
        } catch (ProcessTimedOutException) {
            throw new RuntimeException('media_probe_timeout');
        } catch (Throwable) {
            // Never retain a decoder command, temporary path or its raw output as previous exception.
            throw new RuntimeException('media_probe_failed');
        } finally {
            if ($process->isRunning()) {
                $process->stop(0);
            }
        }
    }
}
