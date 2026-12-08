CREATE TABLE transaction_demo (
    demo_id INT PRIMARY KEY,
    description VARCHAR(100)
);

START TRANSACTION;

INSERT INTO transaction_demo
VALUES (1, 'COMMIT demonstration');

COMMIT;

SELECT * FROM transaction_demo;