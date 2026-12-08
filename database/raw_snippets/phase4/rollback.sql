START TRANSACTION;

INSERT INTO transaction_demo
VALUES (2, 'ROLLBACK demonstration');

ROLLBACK;

SELECT * FROM transaction_demo;