SELECT *
FROM property
WHERE property_id IN (
    SELECT property_id
    FROM listing
);