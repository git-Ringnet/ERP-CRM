<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Phân công P.I.C từng đổi nhầm trạng thái ticket Payment / Công tác sang "Đang thực hiện",
 * làm mất bước BOD duyệt / Kế toán chi. Đưa các ticket bị kẹt về đúng bước, dựa vào lịch sử log.
 */
return new class extends Migration
{
    public function up(): void
    {
        $stuck = DB::table('marketing_requests as r')
            ->join('marketing_tickets as t', 't.id', '=', 'r.marketing_ticket_id')
            ->whereIn('t.type', ['payment', 'business_trip'])
            ->where('r.status', 'in_progress')
            ->pluck('r.id');

        foreach ($stuck as $id) {
            $status = 'pending_approval';
            $comments = DB::table('marketing_request_comments')->where('marketing_request_id', $id)->orderBy('id')->pluck('comment');
            foreach ($comments as $comment) {
                if (str_starts_with($comment, 'BOD đã phê duyệt chi')) {
                    $status = 'pending_payment';
                } elseif (str_starts_with($comment, 'Kế toán đã hoàn tất') || str_starts_with($comment, 'BOD đã duyệt yêu cầu công tác')) {
                    $status = 'completed';
                } elseif (str_starts_with($comment, 'BOD đã từ chối')) {
                    $status = 'rejected';
                }
            }

            DB::table('marketing_requests')->where('id', $id)->update(['status' => $status]);
        }
    }

    public function down(): void
    {
        // Chỉ sửa dữ liệu sai, không hoàn lại.
    }
};
