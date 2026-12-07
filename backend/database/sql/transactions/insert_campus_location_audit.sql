INSERT INTO audit_logs (admin_id, action, target_type, target_id, created_at)
SELECT admins.id, :action, 'campus_location', :location_id, :created_at
FROM admins
WHERE admins.user_id = :user_id;
