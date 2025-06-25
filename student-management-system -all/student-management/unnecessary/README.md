# Unnecessary Files - Moved for Project Cleanup

This folder contains files that were moved from the main project directory to clean up the production environment. These files are preserved here in case they are needed for maintenance, debugging, or reference purposes.

## Categories of Files Moved

### 1. Debug & Test Files
- `debug_faculty.php` - Faculty table debugging script
- `debug_faculty_session.php` - Faculty session debugging
- `debug_students.php` - Student table debugging script
- `test_faculty_login.php` - Faculty login testing script
- `test_faculty_subjects.php` - Faculty subjects testing
- `test_specific_login.php` - Specific login testing
- `faculty_login_test.php` - Faculty login test page
- `verify_login.php` - Login verification script

### 2. Documentation & Credential Files
- `IMPLEMENTATION_COMPLETE.md` - Implementation completion documentation
- `README_FIXES.md` - Database and study materials fixes documentation
- `implementation_progress.md` - Detailed progress tracking
- `final_credentials_display.php` - Final credentials display page
- `final_student_credentials.txt` - Student login credentials file
- `login_credentials.txt` - Login credentials text file
- `student_credentials.php` - Student credentials management

### 3. Data Management & Cleanup Scripts
- `cleanup_unwanted_data.php` - Database cleanup script
- `clean_and_add_students.php` - Student data cleaning and addition
- `add_new_students.php` - Bulk student addition script
- `add_roll_numbers.php` - Roll number addition script
- `fix_passwords.php` - Password fixing script
- `fix_section_assignment.php` - Section assignment fixes
- `fix_subject_assignments.php` - Subject assignment fixes
- `update_faculty_department.php` - Faculty department updates
- `update_student_sections.php` - Student section updates
- `update_subjects_table.php` - Subjects table updates

### 4. Setup & Maintenance Scripts
- `setup_classroom_system.php` - Classroom system setup
- `setup_subject_grades.php` - Subject grades setup
- `check_and_setup.php` - System check and setup
- `check_database_status.php` - Database status checker
- `check_faculty.php` - Faculty data checker
- `check_subjects.php` - Subjects data checker
- `complete_cleanup_and_setup.php` - Complete system cleanup and setup

### 5. SQL Files & Backups
- `create_classroom_tables.sql` - Classroom tables creation script
- `create_subject_grades_tables.sql` - Subject grades tables creation
- `backups/` - Database backup files directory

### 6. Utility Scripts
- `quick_faculty_login.php` - Quick faculty login utility
- `available_roll_numbers.php` - Available roll numbers display
- `roll_numbers_management.php` - Roll number management interface
- `all_students_grades.php` - All students grades display
- `export_excel.php` - Excel export functionality

### 7. Legacy/Unused Course-based Files
These files were replaced when the system moved from course-based to subject-based:
- `course_details.php` - Course details (replaced by subject system)
- `course_forums.php` - Course forums (replaced by subject_forums.php)
- `course_grades.php` - Course grades (replaced by subject-based grading)
- `course_students.php` - Course students (replaced by subject_students.php)
- `student_courses.php` - Student courses (replaced by student_subjects.php)
- `faculty_courses.php` - Faculty courses (replaced by faculty_subjects.php)
- `admin_courses.php` - Admin courses (replaced by admin_subjects.php)
- `admin_course_grades.php` - Admin course grades (replaced by admin_grades.php)

### 8. Additional Utility Files
- `edit.php` - Generic edit functionality
- `save.php` - Generic save functionality
- `view.php` - Generic view functionality

## Important Notes

### Files Kept in Main Directory
The following important files were **NOT** moved and remain in the main project:
- `setup_database.php` - Essential for initial database setup
- `change_password.php` - User password change functionality
- `forgot_password.php` - Password recovery functionality
- `reset_password.php` - Password reset functionality
- All core portal files (student_*, faculty_*, admin_*)
- All active functionality files

### When to Use These Files
- **Debug files**: Use when troubleshooting login or data issues
- **Setup scripts**: Use when setting up new environments or fixing database issues
- **Cleanup scripts**: Use when needing to clean or reorganize data
- **Documentation**: Reference for understanding implementation history

### Restoration
If any of these files are needed, simply move them back to the main project directory.

## Project Status After Cleanup
The main project directory now contains only production-ready files:
- Core portal functionality (student, faculty, admin)
- Active features (schedules, grades, forums, materials)
- Essential utilities (password management, calendar)
- Styling and configuration files
- Upload directories

This cleanup makes the project more maintainable and production-ready while preserving all development and maintenance tools for future use.
