<?php

use Marktic\Credentials\CredentialRequirements\Models\CredentialRequirements;
use Marktic\Credentials\CredentialSubmissions\Models\CredentialSubmissions;
use Marktic\Credentials\CredentialTypes\Models\CredentialTypes;
use Marktic\Credentials\Credentials\Models\Credentials;
use Nip\Container\Container;

require dirname(__DIR__) . '/vendor/autoload.php';

Container::setInstance(new Container());

$container = Container::getInstance();

$container->set('credential_types', new CredentialTypes());
$container->set('credential_credentials', new Credentials());
$container->set('credential_requirements', new CredentialRequirements());
$container->set('credential_submissions', new CredentialSubmissions());
