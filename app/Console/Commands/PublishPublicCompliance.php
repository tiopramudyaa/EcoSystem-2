<?php

namespace App\Console\Commands;

use App\Services\Compliance\PublicCompliancePublication;
use Illuminate\Console\Command;

class PublishPublicCompliance extends Command
{
    protected $signature = 'compliance:publish-public {snapshot : Approved local Compliance snapshot} {--apply : Publish the prepared catalog}';

    protected $description = 'Validate and publish the public subset of a local ADM Compliance snapshot';

    public function handle(PublicCompliancePublication $publication): int
    {
        $snapshot = json_decode(file_get_contents($this->argument('snapshot')), true, flags: JSON_THROW_ON_ERROR);
        $catalog = $publication->prepare($snapshot);

        if ($this->option('apply')) {
            $publication->publish($catalog);
        }
        $counts = [];
        foreach (['categories', 'articles', 'rules', 'sessions', 'compliance', 'media'] as $key) {
            $counts[$key] = count($catalog[$key]);
        }
        $this->line(json_encode($counts + ['embeds' => $catalog['embeds']], JSON_THROW_ON_ERROR));

        return self::SUCCESS;
    }
}
