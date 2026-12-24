<?php

return [
    App\Providers\AppServiceProvider::class,
    App\Modules\Core\Providers\CoreServiceProvider::class,
    App\Modules\Organisation\Providers\OrganisationServiceProvider::class,
    App\Modules\Programmes\Providers\ProgrammesServiceProvider::class,
    App\Modules\Beneficiaries\Providers\BeneficiariesServiceProvider::class,
    App\Modules\Distributions\Providers\DistributionsServiceProvider::class,
    App\Modules\Feedback\Providers\FeedbackServiceProvider::class,
    App\Modules\DataQuality\Providers\DataQualityServiceProvider::class,
    App\Modules\Messaging\Providers\MessagingServiceProvider::class,
    App\Modules\Inventory\Providers\InventoryServiceProvider::class,
    App\Modules\Monitoring\Providers\MonitoringServiceProvider::class,
    App\Modules\Coordination\Providers\CoordinationServiceProvider::class,
    App\Modules\Reporting\Providers\ReportingServiceProvider::class,
];
