-- ResourceHub local test fixtures: role accounts for manual and
-- integration testing (admin / contributor / student).
--
-- Passwords (documented for local development only):
--   admin_test1    -> AdminPass123
--   contrib_test1   -> ContribPass123
--   stu_test1       -> Password123 (created through signup.php)
--
-- Applied with: mysql -u root resourcehub < db/fixtures.sql

USE resourcehub;

INSERT INTO login (username, email, password, role, status) VALUES
  ('admin_test1', 'admin_test1@example.com',
   '$2y$10$hp1Xnfs9XqZelUsCGmYPfOEkYs/U6e4wkFoIpfhMqBh/BYnyDQZWi', 'admin', 'active'),
  ('contrib_test1', 'contrib_test1@example.com',
   '$2y$10$Bz0VnWnFqEMOAwOTdugiX.R.HIagw4/h5DOpIvx71eHAr7IaZ7gTK', 'contributor', 'active')
ON DUPLICATE KEY UPDATE role = VALUES(role), status = VALUES(status);
