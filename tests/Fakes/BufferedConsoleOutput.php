<?php

namespace Laracord\Tests\Fakes;

use LogicException;
use Symfony\Component\Console\Output\BufferedOutput;
use Symfony\Component\Console\Output\ConsoleOutputInterface;
use Symfony\Component\Console\Output\ConsoleSectionOutput;
use Symfony\Component\Console\Output\OutputInterface;

class BufferedConsoleOutput extends BufferedOutput implements ConsoleOutputInterface
{
    /**
     * {@inheritdoc}
     */
    public function getErrorOutput(): OutputInterface
    {
        return $this;
    }

    /**
     * {@inheritdoc}
     */
    public function setErrorOutput(OutputInterface $error): void
    {
        //
    }

    /**
     * {@inheritdoc}
     */
    public function section(): ConsoleSectionOutput
    {
        throw new LogicException('Sections are not supported.');
    }
}
