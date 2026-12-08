SELECT
    p.property_id,
    p.address,
    l.listing_id,
    l.rent_amount,
    l.token_amount
FROM property p
LEFT JOIN listing l
    ON p.property_id = l.property_id

UNION

SELECT
    p.property_id,
    p.address,
    l.listing_id,
    l.rent_amount,
    l.token_amount
FROM property p
RIGHT JOIN listing l
    ON p.property_id = l.property_id;