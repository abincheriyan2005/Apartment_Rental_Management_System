SELECT
    p.property_id,
    p.flat_number,
    p.address,
    l.listing_id,
    l.rent_amount,
    l.token_amount
FROM property p
INNER JOIN listing l
    ON p.property_id = l.property_id;
