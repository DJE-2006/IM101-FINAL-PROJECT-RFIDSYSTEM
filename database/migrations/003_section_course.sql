-- 003_section_course.sql  -  every section's program is a catalog course (runs after the catalog data, 002).
-- Safe to run more than once. A program not in the catalog keeps working: it is added as a course under
-- its own code, named "<code> (from an existing section)", for the admin to rename on Courses & Subjects.
INSERT INTO course (course_code, course_name)
  SELECT DISTINCT s.program, CONCAT(s.program, ' (from an existing section)') FROM section s
   WHERE NOT EXISTS (SELECT 1 FROM course c WHERE c.course_code = s.program);
ALTER TABLE section ADD CONSTRAINT fk_section_course FOREIGN KEY IF NOT EXISTS (program)
    REFERENCES course(course_code) ON DELETE RESTRICT ON UPDATE RESTRICT;
