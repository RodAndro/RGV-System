<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\Inventory;
use App\Models\PhilippineLocation;
use App\Models\User;
use App\Notifications\NewBookingReceived;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class PublicController extends Controller
{
    public function index()
    {
        return view('public.welcome');
    }

    public function bookingForm(Request $request)
    {
        $trackedBooking = null;
        $trackingError = null;

        if ($request->filled('reference')) {
            $ref = trim((string) $request->query('reference'));
            $trackedBooking = Booking::where('reference_number', $ref)->first();
            if (!$trackedBooking) {
                $trackingError = 'No booking found with reference number "' . e($ref) . '". Please check your reference number and try again.';
            }
        }

        return view('public.booking', compact('trackedBooking', 'trackingError'));
    }

    public function storeBooking(Request $request)
    {
        $structuredName = $request->filled('first_name') || $request->filled('surname') || $request->filled('middle_initial');
        $structuredAddress = $request->filled('street_address')
            || $request->filled('street_address_line2')
            || $request->filled('barangay_code')
            || $request->filled('city_municipality_code')
            || $request->filled('region_code');

        $rules = [
            'email' => 'required|email|max:255',
            'contact_number' => 'required|string|max:20',
            'preferred_date' => 'required|date|after:today',
            'preferred_time' => [
                'required',
                function ($attribute, $value, $fail) {
                    $timestamp = strtotime((string) $value);
                    if ($timestamp === false) {
                        return $fail('The preferred time format is invalid.');
                    }
                    $hourMinute = date('H:i', $timestamp);
                    if ($hourMinute < '08:00' || $hourMinute > '17:00') {
                        return $fail('Preferred time must be within office hours (8:00 AM - 5:00 PM).');
                    }
                },
            ],
            'purpose_category' => 'required|string',
            'reason' => 'required|string',
        ];

        if ($structuredName) {
            $rules['first_name'] = 'required|string|max:100';
            $rules['middle_initial'] = 'nullable|string|max:10';
            $rules['surname'] = 'required|string|max:100';
        } else {
            $rules['full_name'] = 'required|string|max:255';
        }

        if ($structuredAddress) {
            $rules['street_address'] = 'required|string|max:255';
            $rules['street_address_line2'] = 'nullable|string|max:255';
            $rules['region_code'] = 'required|string|exists:ph_locations,psgc_id';
            $rules['province_code'] = 'nullable|string|exists:ph_locations,psgc_id';
            $rules['city_municipality_code'] = 'required|string|exists:ph_locations,psgc_id';
            $rules['barangay_code'] = 'required|string|exists:ph_locations,psgc_id';
            $rules['postal_code'] = 'nullable|string|regex:/^\d{4}$/';
        } else {
            $rules['address'] = 'required|string';
        }

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {
            return back()->withErrors($validator)->withInput();
        }

        $firstName = null;
        $middleInitial = null;
        $surname = null;
        $fullName = trim((string) $request->input('full_name'));

        if ($structuredName) {
            $firstName = Str::squish((string) $request->input('first_name'));
            $middleInitial = Str::upper(ltrim(Str::squish((string) $request->input('middle_initial')), '.'));
            $surname = Str::squish((string) $request->input('surname'));
            $fullName = Booking::composeFullName($firstName, $middleInitial, $surname);
        }

        $addressFields = [
            'street_address' => null,
            'street_address_line2' => null,
            'barangay' => null,
            'city_municipality' => null,
            'province' => null,
            'region' => null,
            'postal_code' => null,
            'region_code' => null,
            'province_code' => null,
            'city_municipality_code' => null,
            'barangay_code' => null,
        ];

        $address = trim((string) $request->input('address'));

        if ($structuredAddress) {
            $region = PhilippineLocation::query()->regions()->where('psgc_id', $request->input('region_code'))->first();
            $province = $request->filled('province_code')
                ? PhilippineLocation::query()->provinces()->where('psgc_id', $request->input('province_code'))->first()
                : null;
            $city = PhilippineLocation::query()->cities()->where('psgc_id', $request->input('city_municipality_code'))->first();
            $barangay = PhilippineLocation::query()->barangays()->where('psgc_id', $request->input('barangay_code'))->first();

            $locationErrors = [];

            if ($region === null) {
                $locationErrors['region_code'] = 'Please select a valid region.';
            }

            if ($city === null) {
                $locationErrors['city_municipality_code'] = 'Please select a valid city or municipality.';
            }

            if ($barangay === null) {
                $locationErrors['barangay_code'] = 'Please select a valid barangay.';
            }

            if ($province !== null && $city !== null && $city->province_psgc_id !== null && $city->province_psgc_id !== $province->psgc_id) {
                $locationErrors['province_code'] = 'The selected province does not match the selected city or municipality.';
            }

            if ($region !== null && $city !== null && $city->region_psgc_id !== $region->psgc_id) {
                $locationErrors['city_municipality_code'] = 'The selected city or municipality does not belong to the selected region.';
            }

            if ($city !== null && $barangay !== null && $barangay->city_psgc_id !== $city->psgc_id) {
                $locationErrors['barangay_code'] = 'The selected barangay does not belong to the selected city or municipality.';
            }

            if ($locationErrors !== []) {
                return back()->withErrors($locationErrors)->withInput();
            }

            if ($province === null && $city->province_psgc_id !== null) {
                $province = PhilippineLocation::query()->provinces()->where('psgc_id', $city->province_psgc_id)->first();
            }

            $postalCode = trim((string) $request->input('postal_code'));

            if ($postalCode === '' && $city->postal_code) {
                $postalCode = (string) $city->postal_code;
            }

            $addressFields = [
                'street_address' => Str::squish((string) $request->input('street_address')),
                'street_address_line2' => $request->filled('street_address_line2')
                    ? Str::squish((string) $request->input('street_address_line2'))
                    : null,
                'barangay' => $barangay->name,
                'city_municipality' => $city->name,
                'province' => $province?->name,
                'region' => $region->name,
                'postal_code' => $postalCode !== '' ? $postalCode : null,
                'region_code' => $region->psgc_id,
                'province_code' => $province?->psgc_id,
                'city_municipality_code' => $city->psgc_id,
                'barangay_code' => $barangay->psgc_id,
            ];

            $address = Booking::composeAddress([
                $addressFields['street_address'],
                $addressFields['street_address_line2'],
                $addressFields['barangay'],
                $addressFields['city_municipality'],
                $addressFields['province'],
                $addressFields['region'],
            ]);

            if ($addressFields['postal_code'] !== null) {
                $address .= ' '.$addressFields['postal_code'];
            }
        }

        $booking = Booking::create(array_merge($addressFields, [
            'first_name' => $firstName,
            'middle_initial' => $middleInitial,
            'surname' => $surname,
            'full_name' => $fullName,
            'email' => $request->email,
            'contact_number' => $request->contact_number,
            'address' => $address,
            'preferred_date' => $request->preferred_date,
            'preferred_time' => $request->preferred_time,
            'purpose_category' => $request->purpose_category,
            'reason' => $request->reason,
            'status' => 'pending',
        ]));

        // Send notification to all admins about new booking
        $admins = User::role('admin')->get();
        foreach ($admins as $admin) {
            $admin->notify(new NewBookingReceived($booking));
        }

        return redirect($this->bookingTrackingUrl($booking->reference_number))
            ->with('success', 'Booking submitted successfully! Your reference number is ' . $booking->reference_number);
    }

    public function trackBooking($reference)
    {
        $booking = Booking::where('reference_number', $reference)->first();

        if (!$booking) {
            return redirect($this->bookingTrackingUrl($reference, 'track-section'))
                ->with('error', 'No booking found with reference number "' . $reference . '".');
        }

        return redirect($this->bookingTrackingUrl($booking->reference_number));
    }

    protected function bookingTrackingUrl(string $reference, string $fragment = 'booking-details-view'): string
    {
        return route('booking.form', ['reference' => $reference]) . '#' . $fragment;
    }

    public function searchBooking(Request $request)
    {
        $ref = trim((string) ($request->input('reference_number') ?? $request->query('reference_number') ?? $request->input('reference') ?? $request->query('reference') ?? ''));

        if ($ref === '') {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Please enter a booking reference number.',
                ], 422);
            }
            return redirect(route('booking.form') . '#track-section')
                ->with('error', 'Please enter a booking reference number.');
        }

        $booking = Booking::where('reference_number', $ref)->first();

        if (!$booking) {
            if ($request->expectsJson() || $request->ajax()) {
                return response()->json([
                    'success' => false,
                    'message' => 'No booking found with reference number "' . e($ref) . '". Please check your reference number and try again.',
                ], 404);
            }

            return redirect($this->bookingTrackingUrl($ref, 'track-section'))
                ->with('error', 'No booking found with reference number "' . $ref . '".');
        }

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'booking' => $this->formatBookingForResponse($booking),
            ]);
        }

        return redirect($this->bookingTrackingUrl($booking->reference_number));
    }

    public function formatBookingForResponse(Booking $booking): array
    {
        return [
            'id' => $booking->id,
            'reference_number' => $booking->reference_number,
            'first_name' => $booking->first_name,
            'middle_initial' => $booking->middle_initial,
            'surname' => $booking->surname,
            'full_name' => $booking->full_name,
            'email' => $booking->email,
            'contact_number' => $booking->contact_number,
            'purpose_category' => $booking->purpose_category,
            'purpose_category_label' => $this->formatPurposeCategory($booking->purpose_category),
            'address' => $booking->address,
            'street_address' => $booking->street_address,
            'street_address_line2' => $booking->street_address_line2,
            'barangay' => $booking->barangay,
            'city_municipality' => $booking->city_municipality,
            'province' => $booking->province,
            'region' => $booking->region,
            'postal_code' => $booking->postal_code,
            'preferred_date' => $booking->preferred_date ? $booking->preferred_date->format('Y-m-d') : null,
            'preferred_date_formatted' => $booking->preferred_date ? $booking->preferred_date->format('F d, Y') : '—',
            'preferred_time' => $booking->preferred_time_formatted ?? ($booking->preferred_time ? Carbon::parse($booking->preferred_time)->format('g:i A') : '—'),
            'reason' => $booking->reason ?: '—',
            'status' => $booking->status,
            'status_label' => ucfirst($booking->status),
            'remarks' => $booking->remarks,
            'created_at_formatted' => $booking->created_at ? $booking->created_at->format('F d, Y - g:i A') : '—',
            'approved_at_formatted' => $booking->approved_at ? $booking->approved_at->format('F d, Y - g:i A') : null,
            'rejected_at_formatted' => $booking->rejected_at ? $booking->rejected_at->format('F d, Y - g:i A') : null,
            'completed_at_formatted' => $booking->completed_at ? $booking->completed_at->format('F d, Y - g:i A') : null,
            'cancelled_at_formatted' => $booking->cancelled_at ? $booking->cancelled_at->format('F d, Y - g:i A') : null,
        ];
    }

    protected function formatPurposeCategory(?string $category): string
    {
        return match ($category) {
            'equipment-repair' => 'Equipment Repair',
            'tool-rental' => 'Tool Rental',
            'consultation' => 'Technical Consultation',
            'maintenance' => 'Maintenance Service',
            'other' => 'Other',
            null, '' => '—',
            default => ucfirst(str_replace(['-', '_'], ' ', $category)),
        };
    }

    /**
     * Resolve an inventory item exclusively from its immutable QR token.
     * The token is the only input used for lookup — never an item ID.
     */
    public function qrLookup(string $token)
    {
        abort_unless(preg_match('/\AQR-[A-Z0-9]{32}\z/', $token) === 1, 404);

        $inventory = Inventory::where('qr_token', $token)->firstOrFail();

        return view('public.inventory-qr', compact('inventory'));
    }
}
