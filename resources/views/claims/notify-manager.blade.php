<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<link rel="icon" href="{{ url('images/petro-excel-logo-no-bg.png') }}" type="image/png">
<title>{{ $data['subject'] }}</title>
<style>
    /* Mobile responsiveness */
    @media only screen and (max-width: 620px) {
        .container {
            width: 100% !important;
            border-radius: 0 !important;
        }

        .content {
            padding: 20px !important;
        }

        .header,
        .footer {
            padding: 20px !important;
        }
    }
</style>

</head>

<body style="margin:0; padding:0; background-color:#eef1f5; font-family: Arial, sans-serif;">

<!-- FULL HEIGHT WRAPPER (centers vertically + horizontally) -->
<table width="100%" height="100%" cellpadding="0" cellspacing="0" style="background-color:#eef1f5; min-height:100vh;">
    <tr>
        <td align="center" valign="middle" style="padding:10px;">

            <!-- CARD -->
            <table cellpadding="0" cellspacing="0" class="container"
                   style="width:100%; max-width:600px; background:#ffffff; border-radius:8px; overflow:hidden; border:1px solid #e5e7eb; box-shadow: 0 4px 6px -1px rgba(0,0,0,0.1);">

                <!-- HEADER -->
                <tr>
                    <td align="center" style="padding: 32px 0 20px 0;">
                        <table cellpadding="0" cellspacing="0">
                            <tr>
                                <td align="center" style="padding-bottom: 12px;">
                                    <img src="{{ url('images/petro-excel-logo-no-bg.png') }}" width="50">
                                </td>
                            </tr>
                            <tr>
                                <td align="center">
                                    <span style="font-size: 22px; font-weight: 700; color: #111827;">
                                        Petro-Excel Sdn Bhd
                                    </span>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>

                <tr>
                    <td style="padding: 0 40px;">
                        <div style="height: 1px; background-color: #f3f4f6; width: 100%;"></div>
                    </td>
                </tr>

                <!-- CONTENT -->
                <tr>
                    <td class="content" style="padding: 40px; color: #374151;">

                        <h2 style="margin: 0 0 20px 0; font-size: 20px; color: #111827; font-weight: 600; text-align: center;">
                            {{ $data['title'] ?? 'Claim Pending Approval' }}
                        </h2>

                        <p style="margin: 0 0 16px 0; font-size: 16px; line-height: 1.5;">
                            Hello <strong>{{ $data['name'] }}</strong>,
                        </p>

                        <p style="margin: 0 0 24px 0; font-size: 16px; line-height: 1.6;">
                            @if(isset($data['is_applicant_notification']) && $data['is_applicant_notification'])
                                Your claim application has been {{ $data['status_text'] ?? 'reviewed' }}. Please refer to the claim item status below.
                            @else
                                A claim application has been submitted by <strong>{{ $data['applicant_name'] }}</strong> ({{ $data['applicant_email'] }}{{ $data['applicant_phone_number'] ? ', ' . $data['applicant_phone_number'] : '' }}) and is {{ $data['status_text'] ?? 'pending your approval' }}.
                            @endif
                        </p>

                        <table width="100%" cellpadding="0" cellspacing="0" style="margin: 24px 0; border:1px solid #e5e7eb; border-radius:8px; overflow:hidden;">
                            <tr>
                                <td colspan="{{ isset($data['show_item_status']) && $data['show_item_status'] ? 4 : 3 }}" style="padding:14px 16px; background:#111827; color:#ffffff; font-size:15px; font-weight:600;">
                                    Claim Details
                                </td>
                            </tr>
                            <tr>
                                <td colspan="{{ isset($data['show_item_status']) && $data['show_item_status'] ? 4 : 3 }}" style="padding:14px 16px; background:#f9fafb; border-bottom:1px solid #e5e7eb;">
                                    <div style="font-size:13px; color:#6b7280; margin-bottom:4px;">Claim</div>
                                    <div style="font-size:15px; font-weight:600; color:#111827;">{{ $data['claim_header']->name }}</div>
                                </td>
                            </tr>
                            <tr>
                                <td colspan="{{ isset($data['show_item_status']) && $data['show_item_status'] ? 4 : 3 }}" style="padding:14px 16px; background:#f9fafb; border-bottom:1px solid #e5e7eb;">
                                    <div style="font-size:13px; color:#6b7280; margin-bottom:4px;">Submitted At</div>
                                    <div style="font-size:15px; font-weight:600; color:#111827;">{{ $data['submitted_at'] }}</div>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding:10px 12px; background:#f9fafb; color:#6b7280; font-size:13px; font-weight:600; width:8%;">
                                    #
                                </td>
                                <td style="padding:10px 12px; background:#f9fafb; color:#6b7280; font-size:13px; font-weight:600;">
                                    Item
                                </td>
                                <td align="right" style="padding:10px 12px; background:#f9fafb; color:#6b7280; font-size:13px; font-weight:600; width:24%;">
                                    Amount
                                </td>
                                @if(isset($data['show_item_status']) && $data['show_item_status'])
                                    <td style="padding:10px 12px; background:#f9fafb; color:#6b7280; font-size:13px; font-weight:600; width:20%;">
                                        {{ ($data['item_status_stage'] ?? 'director') === 'manager' ? 'Manager Decision' : 'Director Decision' }}
                                    </td>
                                @endif
                            </tr>
                            @foreach($data['claim_items'] as $item)
                                <tr>
                                    <td style="padding:12px; color:#111827; font-size:14px; border-top:1px solid #e5e7eb;">
                                        {{ $loop->iteration }}
                                    </td>
                                    <td style="padding:12px; color:#111827; font-size:14px; border-top:1px solid #e5e7eb;">
                                        <div style="font-weight:600;">{{ $item->name }}</div>
                                        @if($item->remark)
                                            <div style="margin-top:4px; color:#6b7280; font-size:12px; line-height:1.5;">{{ $item->remark }}</div>
                                        @endif
                                        @if($item->attachment_path)
                                            <div style="margin-top:6px; font-size:12px; line-height:1.5;">
                                                <a href="{{ asset(\Illuminate\Support\Facades\Storage::disk('public')->url($item->attachment_path)) }}" target="_blank" style="color:#17a2b8; text-decoration:none; font-weight:600;">View Attachment</a>
                                            </div>
                                        @endif
                                    </td>
                                    <td align="right" style="padding:12px; color:#111827; font-size:14px; font-weight:600; border-top:1px solid #e5e7eb;">
                                        {{ number_format($item->amount, 2) }}
                                    </td>
                                    @if(isset($data['show_item_status']) && $data['show_item_status'])
                                        <td style="padding:12px; color:#111827; font-size:14px; font-weight:600; border-top:1px solid #e5e7eb;">
                                            @php
                                                $item_approved = ($data['item_status_stage'] ?? 'director') === 'manager'
                                                    ? $item->manager_approved
                                                    : $item->director_approved;
                                            @endphp
                                            {{ $item_approved === null ? 'Pending' : ($item_approved ? 'Approved' : 'Rejected') }}
                                        </td>
                                    @endif
                                </tr>
                            @endforeach
                            <tr>
                                <td colspan="{{ isset($data['show_item_status']) && $data['show_item_status'] ? 3 : 2 }}" align="right" style="padding:14px 12px; background:#f9fafb; color:#111827; font-size:14px; font-weight:600; border-top:1px solid #e5e7eb;">
                                    {{ $data['total_label'] ?? 'Total Amount' }}
                                </td>
                                <td align="right" style="padding:14px 12px; background:#f9fafb; color:#111827; font-size:15px; font-weight:700; border-top:1px solid #e5e7eb;">
                                    {{ number_format($data['total_amount'], 2) }}
                                </td>
                            </tr>
                        </table>

                        @if(isset($data['action_url']) && $data['action_url'])
                            <table cellpadding="0" cellspacing="0" align="center" style="margin: 28px auto 0 auto;">
                                <tr>
                                    <td align="center" style="background-color:#111827; border-radius:6px;">
                                        <a href="{{ $data['action_url'] }}"
                                           style="display:inline-block; padding:13px 24px; color:#ffffff; text-decoration:none; font-size:14px; font-weight:600;">
                                            {{ $data['action_label'] ?? 'Review Claim' }}
                                        </a>
                                    </td>
                                </tr>
                            </table>
                        @else
                            <p style="margin: 0; font-size: 14px; color: #6b7280; line-height: 1.6;">
                                {{ $data['footer_message'] ?? 'Please log in to PE Portal to review the claim application.' }}
                            </p>
                        @endif

                    </td>
                </tr>

                <!-- FOOTER -->
                <tr>
                    <td class="footer" style="padding: 32px 40px; background-color: #f9fafb; border-top: 1px solid #e5e7eb; text-align: center;">

                        <!-- Auto-generated notice -->
                        <p style="margin: 0 0 24px 0; font-size: 12px; color: #9ca3af;">
                            This is an automated system-generated email. Please do not reply to this message.
                        </p>

                        <p style="margin: 0 0 8px 0; font-size: 12px; color: #6b7280; font-weight: 600;">
                            Petro-Excel Sdn Bhd
                        </p>

                        <p style="margin: 0; font-size: 12px; color: #9ca3af; line-height: 18px;">
                            Lot 1236 & 1237,<br>
                            Senadin Venture Light Industrial Park,<br>
                            Jalan Lutong - Kuala Baram,<br>
                            98000 Miri, Sarawak.<br>
                        </p>

                        <p style="margin: 16px 0 0 0; font-size: 12px; color: #9ca3af;">
                            © {{ date('Y') }} Petro-Excel Sdn Bhd. All rights reserved.
                        </p>

                    </td>
                </tr>

            </table>

        </td>
    </tr>
</table>

</body>
</html>
