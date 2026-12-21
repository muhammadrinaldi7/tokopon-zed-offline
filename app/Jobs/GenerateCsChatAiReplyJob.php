<?php

namespace App\Jobs;

use App\Services\CsChatAiService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class GenerateCsChatAiReplyJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 2;

    public int $timeout = 60;

    public int $backoff = 5;

    public function __construct(
        public int $conversationId,
        public int $triggerMessageId,
        public int $debounceSeconds = 0,
    ) {
    }

    public function handle(CsChatAiService $aiService): void
    {
        if (!app()->runningUnitTests()) {
            @ignore_user_abort(true);
            @set_time_limit(120);

            $wait = max(0, min(15, $this->debounceSeconds));
            if ($wait > 0) {
                sleep($wait);
            }
        }

        $aiService->sendAutoReplyForConversation($this->conversationId, $this->triggerMessageId);
    }
}
