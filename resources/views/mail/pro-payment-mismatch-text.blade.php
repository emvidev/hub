DOKU payment amount mismatch detected. Pro was NOT activated.

Order number: {{ $payment->order_number }}
Workspace ID: {{ $payment->workspace_id }}
Expected amount (IDR): {{ $payment->amount_idr }}
Received amount (IDR): {{ $receivedAmountIdr }}
