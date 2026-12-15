<?php

declare(strict_types=1);

namespace Nebula\SampleData\Plugin;

use Magento\Framework\App\Config\ReinitableConfigInterface;
use Nebula\Seed\Model\Generator\ConfigGenerator;
use Nebula\Seed\Model\Run\RunContext;
use Symfony\Component\Console\Output\OutputInterface;

/**
 * The engine writes config straight to the database, while the running process keeps the values
 * it loaded at start. Without a reload the order phase sees bank transfer and cash on delivery
 * as inactive on a first install.
 */
class RefreshConfig
{
    public function __construct(
        private readonly ReinitableConfigInterface $config
    ) {
    }

    /**
     * @param ConfigGenerator $subject
     * @param mixed $result
     * @param RunContext $context
     * @param OutputInterface $output
     * @return mixed
     */
    public function afterGenerate(ConfigGenerator $subject, mixed $result, RunContext $context, OutputInterface $output): mixed
    {
        $this->config->reinit();

        return $result;
    }
}
