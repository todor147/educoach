-- Optional upgrade for a database created before December 2026 (TiDB or MariaDB).
-- The site works without it. It only adds things, so it is safe to run more than once.
-- Take a backup first.

-- Lets an admin approve or reject reviews. Existing reviews stay visible.
ALTER TABLE Reviews ADD COLUMN IF NOT EXISTS status ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'approved';

-- Custom category a coach can type when setting up a profile.
ALTER TABLE Coaches ADD COLUMN IF NOT EXISTS custom_category VARCHAR(100) NULL;

-- A coach's reply to a review.
CREATE TABLE IF NOT EXISTS ReviewResponses (
    response_id INT PRIMARY KEY AUTO_INCREMENT,
    review_id INT,
    response TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Notes left when an inquiry is accepted or declined.
CREATE TABLE IF NOT EXISTS InquiryNotes (
    note_id INT PRIMARY KEY AUTO_INCREMENT,
    inquiry_id INT NOT NULL,
    user_id INT NOT NULL,
    note TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY inquiry_id (inquiry_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
