<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

class NotificationController extends Controller
{
    public function unreadCount()
    {
        $user = Auth::user();
        $summary = $user->unreadNotifications()
            ->selectRaw(
                'COUNT(*) as count, COUNT(CASE WHEN type = ? THEN 1 END) as booking_count, COUNT(CASE WHEN type = ? THEN 1 END) as borrow_request_count',
                ['booking', 'borrow_request']
            )
            ->first();

        return response()->json([
            'count' => (int) $summary->count,
            'request_updates' => [
                'work_request' => $user->isAdmin() && (int) $summary->booking_count > 0,
                'borrow_request' => $user->isAdmin() && (int) $summary->borrow_request_count > 0,
                'work_request_count' => $user->isAdmin() ? (int) $summary->booking_count : 0,
                'borrow_request_count' => $user->isAdmin() ? (int) $summary->borrow_request_count : 0,
            ],
            'notifications' => $user->unreadNotifications()->latest()->take(5)->get()->map(fn ($n) => [
                'id' => $n->id,
                'title' => $n->title,
                'message' => Str::limit($n->message, 80),
                'link' => $n->link ?: route('admin.notifications.index'),
                'open_url' => route('admin.notifications.open', $n->id),
                'created_at' => $n->created_at->diffForHumans(),
            ]),
        ]);
    }

    public function index()
    {
        $user = Auth::user();
        $notifications = $user->notifications()->latest()->paginate(20);
        $unreadCount = $user->unreadNotifications()->count();
        
        return view('admin.notifications.index', compact('notifications', 'unreadCount'));
    }

    public function markAsRead($id)
    {
        $user = Auth::user();
        $notification = $user->notifications()->findOrFail($id);
        $notification->markAsRead();
        
        return back()->with('success', 'Notification marked as read.');
    }

    public function open($id)
    {
        $user = Auth::user();
        $notification = $user->notifications()->findOrFail($id);
        $notification->markAsRead();

        return redirect($notification->link ?: route('admin.notifications.index'));
    }

    public function markAllAsRead()
    {
        $user = Auth::user();
        $user->unreadNotifications()->update(['is_read' => true, 'read_at' => now()]);
        
        return back()->with('success', 'All notifications marked as read.');
    }

    public function destroy($id)
    {
        $user = Auth::user();
        $notification = $user->notifications()->findOrFail($id);
        $notification->delete();
        
        return back()->with('success', 'Notification deleted successfully.');
    }

    public function clearAll()
    {
        $user = Auth::user();
        $user->notifications()->delete();
        
        return back()->with('success', 'All notifications cleared successfully.');
    }
}
