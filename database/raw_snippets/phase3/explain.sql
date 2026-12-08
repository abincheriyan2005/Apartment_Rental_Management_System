EXPLAIN
SELECT
    u.name,
    p.flat_number,
    l.rent_amount
FROM users u
INNER JOIN property p
    ON u.user_id = p.owner_id
INNER JOIN listing l
    ON p.property_id = l.property_id;