<?php

declare(strict_types=1);

namespace App\Command;

use App\DataFixtures\MaterialImporter;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;

#[AsCommand(
    name: 'app:import-materials',
    description: 'Import materials from the material list',
)]
class ImportMaterialsCommand extends Command
{
    public function __construct(
        private readonly MaterialImporter $materialImporter,
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->materialImporter->run();

        $output->writeln('Materials imported.');

        return Command::SUCCESS;
    }
}
