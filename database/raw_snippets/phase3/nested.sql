SELECT
    listing_id,
    property_id,
    rent_amount,
    token_amount
FROM listing
WHERE rent_amount > (
    SELECT AVG(rent_amount)
    FROM listing
);