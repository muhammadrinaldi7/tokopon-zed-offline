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
    ) {
    }

    public function handle(CsChatAiService $aiService): void
    {
        $aiService->sendAutoReplyForConversation($this->conversationId, $this->triggerMessageId);
    }
}
