START TRANSACTION;

INSERT INTO transaction_demo
VALUES (3, 'First record');

SAVEPOINT sp1;

INSERT INTO transaction_demo
VALUES (4, 'Second record');

ROLLBACK TO sp1;

COMMIT;

SELECT * FROM transaction_demo;