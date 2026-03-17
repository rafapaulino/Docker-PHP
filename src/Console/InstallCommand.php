<?php

namespace Rafapaulino\DockerPhp\Console;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Filesystem\Filesystem;

class InstallCommand extends Command
{
    protected static $defaultName = 'docker-php:install';

    protected function configure()
    {
        $this
            ->setDescription('Instala os arquivos Docker para o ambiente de desenvolvimento.')
            ->addOption('with', null, InputOption::VALUE_OPTIONAL, 'Os serviços a serem incluídos (nginx, mysql, pgsql, redis, mailpit).', 'nginx,mysql,redis,mailpit');
    }

    protected function execute(InputInterface $input, OutputInterface $output)
    {
        $filesystem = new Filesystem();
        $destinationPath = getcwd();

        // Publicar o script bin/docker-php
        $filesystem->copy(__DIR__ . '/../../bin/docker-php', $destinationPath . '/bin/docker-php');
        $filesystem->chmod($destinationPath . '/bin/docker-php', 0755);

        // Publicar o docker-compose.yml
        $this->publishDockerCompose($filesystem, $destinationPath, $input, $output);

        // Publicar os Dockerfiles do PHP
        $this->publishDockerfiles($filesystem, $destinationPath, $output);

        // Publicar o .env.example de base
        $this->publishEnv($filesystem, $destinationPath, $output);

        $output->writeln('<info>Arquivos Docker instalados com sucesso!</info>');

        return Command::SUCCESS;
    }

    protected function publishEnv(Filesystem $filesystem, $destinationPath, OutputInterface $output)
    {
        $envStubPath = __DIR__ . '/../../stubs/env.stub';
        $envTarget = $destinationPath . '/.env.example';

        if ($filesystem->exists($envStubPath) && !$filesystem->exists($envTarget)) {
            $filesystem->copy($envStubPath, $envTarget);
            $output->writeln('<info>Arquivo .env.example publicado.</info>');
        }
    }

    protected function publishDockerCompose(Filesystem $filesystem, $destinationPath, InputInterface $input, OutputInterface $output)
    {
        $services = explode(',', $input->getOption('with'));
        $stub = file_get_contents(__DIR__ . '/../../stubs/docker-compose.stub');

        $serviceStubs = [];
        $dependsOn = [];
        foreach ($services as $service) {
            $service = trim($service);
            if ($filesystem->exists(__DIR__ . '/../../stubs/' . $service . '.stub')) {
                $serviceStubs[] = file_get_contents(__DIR__ . '/../../stubs/' . $service . '.stub');
                if (in_array($service, ['mysql', 'pgsql', 'redis'])) {
                    $dependsOn[] = "            - {$service}";
                }
            }
        }

        $stub = str_replace('{{ services }}', implode("\n", $serviceStubs), $stub);
        $stub = str_replace('{{ services_depends_on }}', implode("\n", $dependsOn), $stub);

        $filesystem->dumpFile($destinationPath . '/docker-compose.yml', $stub);
        $output->writeln('<info>docker-compose.yml publicado com os serviços: ' . implode(', ', $services) . '</info>');

        if (in_array('nginx', $services)) {
            $nginxStubPath = __DIR__ . '/../../stubs/nginx.conf.stub';
            $nginxConfigTarget = $destinationPath . '/docker/nginx/default.conf';
            if ($filesystem->exists($nginxStubPath)) {
                $filesystem->mkdir(dirname($nginxConfigTarget), 0755, true);
                $filesystem->copy($nginxStubPath, $nginxConfigTarget);
                $output->writeln('<info>Configuração do Nginx publicada em ' . $nginxConfigTarget . '</info>');
            }
        }
    }

    protected function publishDockerfiles(Filesystem $filesystem, $destinationPath, OutputInterface $output)
    {
        $phpVersions = ['7.3', '7.4', '8.0', '8.1', '8.2', '8.3', '8.4', '8.5']; // Exemplo de versões suportadas

        foreach ($phpVersions as $version) {
            $sourcePath = __DIR__ . '/../../stubs/php' . $version . '.Dockerfile.stub';
            $targetPath = $destinationPath . '/docker/php-fpm-' . $version . '/Dockerfile';
            if ($filesystem->exists($sourcePath)) {
                $filesystem->mkdir(dirname($targetPath), 0755, true);
                $filesystem->copy($sourcePath, $targetPath);
                $output->writeln('<info>Dockerfile para PHP ' . $version . ' publicado em ' . $targetPath . '</info>');
            }
        }
    }
}
