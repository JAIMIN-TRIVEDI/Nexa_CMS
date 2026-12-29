CREATE USER 'nexa_app'@'%' IDENTIFIED BY '__APP__';
GRANT SELECT, INSERT, UPDATE, DELETE ON nexa_db.* TO 'nexa_app'@'%';
