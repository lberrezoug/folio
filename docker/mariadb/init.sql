-- Database dedicated to the tests, so that the development database is never emptied.
CREATE DATABASE IF NOT EXISTS folio_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
GRANT ALL PRIVILEGES ON folio_test.* TO 'folio'@'%';
