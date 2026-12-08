DELIMITER //

CREATE FUNCTION GetBookingTotalPayment(b_id INT)
RETURNS DECIMAL(10,2)
DETERMINISTIC
BEGIN
    DECLARE total_amount DECIMAL(10,2);

    SELECT COALESCE(SUM(amount), 0)
    INTO total_amount
    FROM payment
    WHERE booking_id = b_id;

    RETURN total_amount;
END //

DELIMITER ;