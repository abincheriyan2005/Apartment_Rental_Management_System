CREATE VIEW property_listing_view AS
SELECT
    u.user_id,
    u.name AS owner_name,
    u.email,
    p.property_id,
    p.flat_number,
    p.address,
    p.bedrooms,
    p.flat_type,
    l.listing_id,
    l.rent_amount,
    l.token_amount,
    l.listing_date,
    l.available_from
FROM users u
INNER JOIN property p
    ON u.user_id = p.owner_id
INNER JOIN listing l
    ON p.property_id = l.property_id;