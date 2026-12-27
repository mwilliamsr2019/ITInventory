ALTER TABLE inventory_items
    MODIFY COLUMN serial_number VARCHAR(100) NULL,
    MODIFY COLUMN property_number VARCHAR(100) NULL,
    ADD COLUMN asset_tag VARCHAR(100) NULL,
    ADD COLUMN chassis_type VARCHAR(100) NULL,
    ADD UNIQUE KEY uq_inventory_asset_tag (asset_tag);

UPDATE inventory_items SET site = 'Gaithersburg' WHERE site = 'Gathersburg';
