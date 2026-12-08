SELECT
    booking_id,
    GetBookingTotalPayment(booking_id) AS total_payment
FROM booking;