-- ResourceHub catalog seed data.
--
-- Seeds the Academic Catalog with the departments, years, semesters, and
-- courses that were previously hardcoded across the React year pages
-- (BooksSecondYear..FifthYear.jsx, HandoutsSecondYear..FifthYear.jsx).
-- Where the books and handouts pages disagreed for the same semester, the
-- union of both course lists is seeded; "IPII" is normalized to
-- "Internet Programming 2". Safe to run repeatedly.
--
-- Applied with: mysql -u root resourcehub < db/seed.sql

USE resourcehub;

INSERT INTO departments (name) VALUES ('Software Engineering');
SET @dept = (SELECT id FROM departments WHERE name = 'Software Engineering' LIMIT 1);

INSERT IGNORE INTO courses (department_id, name, year, semester) VALUES
  -- Year 2, Semester 1
  (@dept, 'Discrete Mathematics', 2, 1),
  (@dept, 'Introduction to Software Engineering', 2, 1),
  (@dept, 'Probability and Statistics', 2, 1),
  (@dept, 'History', 2, 1),
  (@dept, 'Fundamentals of Programming C++ 1', 2, 1),
  (@dept, 'Global Trends', 2, 1),
  -- Year 2, Semester 2
  (@dept, 'Fundamentals of Programming C++ 2', 2, 2),
  (@dept, 'Digital Logic Design', 2, 2),
  (@dept, 'Data Communication and Computer Networks', 2, 2),
  (@dept, 'Database Systems', 2, 2),
  (@dept, 'Economics', 2, 2),
  -- Year 3, Semester 1
  (@dept, 'Object Oriented Programming', 3, 1),
  (@dept, 'Data Structures and Algorithms', 3, 1),
  (@dept, 'Computer Organization and Architecture', 3, 1),
  (@dept, 'Internet Programming 1', 3, 1),
  (@dept, 'System Analysis and Modelling', 3, 1),
  -- Year 3, Semester 2
  (@dept, 'Internet Programming 2', 3, 2),
  (@dept, 'Operating Systems', 3, 2),
  (@dept, 'Software Requirements Engineering', 3, 2),
  (@dept, 'Advanced Programming', 3, 2),
  (@dept, 'Flat', 3, 2),
  -- Year 4, Semester 1 (union of books and handouts page lists)
  (@dept, 'Principles of Compiler Design', 4, 1),
  (@dept, 'Mobile Computing and Programming', 4, 1),
  (@dept, 'Software Design and Architecture', 4, 1),
  (@dept, 'Introduction to Artificial Intelligence', 4, 1),
  (@dept, 'Computer Graphics', 4, 1),
  (@dept, 'Integrated Engineering Team Project', 4, 1),
  -- Year 4, Semester 2
  (@dept, 'Embedded Systems', 4, 2),
  (@dept, 'Software Project Management', 4, 2),
  (@dept, 'Software Quality Assurance and Testing', 4, 2),
  (@dept, 'Research Methods in Software Engineering', 4, 2),
  (@dept, 'Human Computer Interaction', 4, 2),
  (@dept, 'Introduction to Machine Learning', 4, 2),
  (@dept, 'Industrial Internship', 4, 2),
  -- Year 5, Semester 1
  (@dept, 'Senior Research Project Phase 1', 5, 1),
  (@dept, 'Software Configuration Management', 5, 1),
  (@dept, 'Elective 1', 5, 1),
  (@dept, 'Computer System Security', 5, 1),
  (@dept, 'Software Component Design', 5, 1),
  (@dept, 'Open Source Software Paradigms', 5, 1),
  (@dept, 'Distributed Systems', 5, 1),
  -- Year 5, Semester 2
  (@dept, 'Senior Research Project Phase 2', 5, 2),
  (@dept, 'Elective 2', 5, 2),
  (@dept, 'Software Evolution and Maintenance', 5, 2),
  (@dept, 'Software Defined System', 5, 2),
  (@dept, 'Selected Topics in Software Engineering', 5, 2);
