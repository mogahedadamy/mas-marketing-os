<?php

namespace App\Modules\Campaign;

use App\Models\CampaignAssignment;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;

final class CampaignPlanner
{
    public function __construct(private readonly CampaignSkills $skills) {}

    public function plan(Conversation $conversation, Message $message, string $brief): string
    {
        return DB::transaction(function () use ($conversation, $message, $brief): string {
            $source = $conversation->messages()->whereKey($message->id)
                ->where('role', 'owner')->where('intent', 'strategy')->where('source', 'local')
                ->whereHas('conversation.user', fn ($query) => $query->where('owner_slot', User::OWNER_SLOT))
                ->lockForUpdate()->first();
            if ($source === null || trim($brief) === '') {
                throw new DomainException('Missing local strategy brief.');
            }

            $assignments = CampaignAssignment::query()->where('message_id', $source->id)
                ->orderBy('position')->lockForUpdate()->get();
            if ($assignments->isEmpty()) {
                foreach ($this->skills->assignments($brief) as $department => $output) {
                    $assignments->push(CampaignAssignment::query()->create([
                        'message_id' => $source->id, 'position' => $assignments->count() + 1,
                        'department' => $department, 'skill_key' => 'campaign-'.$department,
                        'skill_version' => CampaignSkills::VERSION, 'output' => $output,
                    ]));
                }
            }

            $results = $assignments->map(fn (CampaignAssignment $row) => $row->output['text']);

            return "خطة حملة محلية للمراجعة\n\n".$results->implode("\n\n")
                ."\n\nراجع الهدف والجمهور، ثم اطلب مسودة من مسار المحتوى. لم يُنشر أو يُجدول أي شيء.";
        });
    }
}
