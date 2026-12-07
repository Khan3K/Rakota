-- Per-course topic hints, e.g. "C++ programming, loops, pointers, classes".
-- The vision reader uses these to match an image's content to a folder even
-- when the folder name is only a course code.
ALTER TABLE subjects ADD COLUMN topics TEXT;
