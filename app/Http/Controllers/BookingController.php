<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Event;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use App\Mail\BookingConfirmation;

class BookingController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    // Show all bookings
    public function index(Request $request)
    {
        $userId = Auth::id();

        $query = Booking::with('event')
            ->where('user_id', $userId);

        if ($request->search) {

            $search = $request->search;

            $query->whereHas('event', function ($q) use ($search) {
                $q->where('title', 'like', "%$search%");
            });
        }

        if ($request->event_id) {
            $query->where('event_id', $request->event_id);
        }

        $bookings = $query->orderBy('created_at', 'desc')->paginate(10);

        $events = Event::orderBy('title')->get();

        return view('bookings.index', compact('bookings', 'events'));
    }

    // Show booking form
    public function create()
    {
        $events = Event::orderBy('title')->get();

        return view('bookings.create', compact('events'));
    }

    // STORE BOOKING
    public function store(Request $request)
    {
        $request->validate([
            'event_id' => 'required|exists:events,id',
            'tickets' => 'required|integer|min:1',
        ]);

        DB::beginTransaction();

        try {

            $event = Event::where('id', $request->event_id)
                ->lockForUpdate()
                ->firstOrFail();

            $totalBooked = $event->bookings()->sum('tickets');

            $availableSeats = $event->capacity - $totalBooked;

            // CHECK SEATS
            if ($request->tickets > $availableSeats) {

                DB::rollBack();

                return back()->withErrors([
                    'tickets' => "Only $availableSeats seats available."
                ]);
            }

            // CREATE BOOKING
            $booking = Booking::create([
                'user_id' => Auth::id(),
                'event_id' => $event->id,
                'tickets' => $request->tickets,
            ]);

            DB::commit();

            // SEND MAIL
            try {

                Mail::to(Auth::user()->email)
                    ->send(new BookingConfirmation($booking));

            } catch (\Exception $mailError) {

                // Mail error ignore
            }

            return redirect()
                ->route('bookings.index')
                ->with('success', 'Booking successful!');

        } catch (\Exception $e) {

            DB::rollBack();

            return back()->withErrors([
                'tickets' => $e->getMessage()
            ]);
        }
    }

    // SHOW SINGLE BOOKING
    public function show(Booking $booking)
    {
        return view('bookings.show', compact('booking'));
    }

    // CREATE BOOKING FOR EVENT
    public function createForEvent(Event $event)
    {
        return view('bookings.create', [
            'events' => collect([$event]),
            'selectedEvent' => $event->id,
        ]);
    }

    // EDIT BOOKING
    public function edit(Booking $booking)
    {
        $events = Event::orderBy('title')->get();

        $users = \App\Models\User::orderBy('name')->get();

        return view('bookings.edit', compact('booking', 'events', 'users'));
    }

    // UPDATE BOOKING
    public function update(Request $request, Booking $booking)
    {
        $request->validate([
            'event_id' => 'required|exists:events,id',
            'tickets' => 'required|integer|min:1',
        ]);

        DB::beginTransaction();

        try {

            $event = Event::where('id', $request->event_id)
                ->lockForUpdate()
                ->firstOrFail();

            $totalBooked = $event->bookings()->sum('tickets') - $booking->tickets;

            $availableSeats = $event->capacity - $totalBooked;

            if ($request->tickets > $availableSeats) {

                DB::rollBack();

                return back()->withErrors([
                    'tickets' => "Only $availableSeats seats available."
                ]);
            }

            $booking->update([
                'event_id' => $event->id,
                'tickets' => $request->tickets,
            ]);

            DB::commit();

            return redirect()
                ->route('bookings.index')
                ->with('success', 'Booking updated successfully!');

        } catch (\Exception $e) {

            DB::rollBack();

            return back()->withErrors([
                'tickets' => $e->getMessage()
            ]);
        }
    }

    // DELETE BOOKING
    public function destroy(Booking $booking)
    {
        $booking->delete();

        return redirect()
            ->route('bookings.index')
            ->with('success', 'Booking deleted successfully!');
    }
}