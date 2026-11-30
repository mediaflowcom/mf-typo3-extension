#
# Table structure for table 'tt_content'
#
CREATE TABLE tt_content (
    tx_mediaflow_id int(11) DEFAULT '0' NOT NULL,
    tx_mediaflow_embed_code text,
    tx_mediaflow_embed_method varchar(20) DEFAULT '' NOT NULL,
    tx_mediaflow_poster text
);

#
# Table structure for table 'sys_file_metadata'
#
CREATE TABLE sys_file_metadata (
    tx_mediaflow_id int(11) DEFAULT '0' NOT NULL
);
