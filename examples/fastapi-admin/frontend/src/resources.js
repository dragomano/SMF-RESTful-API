const name = { key: 'name', label: 'Name', required: true, fullWidth: true }
const description = { key: 'description', label: 'Description', type: 'textarea', default: '' }

export const groupTypes = ['Private', 'Protected', 'Requestable', 'Public']

export const resources = {
  categories: {
    label: 'Categories', title: 'name', create: 'Create category',
    columns: [['description', 'Description'], ['can_collapse', 'Collapsible']],
    fields: [name, description, { key: 'can_collapse', label: 'Allow collapsing', type: 'checkbox', default: true }],
    ordered: true,
    deleteHint: 'SMF will also delete the boards and topics in this category.',
  },
  boards: {
    label: 'Boards', title: 'name', create: 'Create board',
    columns: [['category', 'Category'], ['parent', 'Parent board'], ['num_topics', 'Topics'], ['num_posts', 'Posts']],
    fields: [
      name, description,
      { key: 'category', label: 'Category', options: 'categories', required: true },
      { key: 'parent', label: 'Parent board', options: 'parents', default: 0 },
      { key: 'member_groups', label: 'Allow access', type: 'multi', options: 'accessGroups', default: [-1, 0] },
      { key: 'deny_member_groups', label: 'Deny access', type: 'multi', options: 'accessGroups', default: [] },
    ],
    refs: ['categories', 'boards', 'groups'],
    ordered: true,
    deleteHint: 'SMF will also delete the topics and child boards in this board.',
  },
  topics: {
    label: 'Topics', title: 'subject', create: 'Create topic',
    columns: [['board', 'Board'], ['starter', 'Author'], ['num_replies', 'Replies'], ['state', 'Status']],
    fields: [
      { key: 'subject', label: 'Subject', required: true },
      { key: 'board', label: 'Board', options: 'boards', required: true },
      { key: 'body', source: 'body_raw', label: 'Body (BBCode)', type: 'bbcode', required: true },
      { key: 'locked', label: 'Locked', type: 'checkbox', default: false },
      { key: 'is_sticky', label: 'Pinned', type: 'checkbox', default: false },
      { key: 'approved', label: 'Approved', type: 'checkbox', default: true },
    ],
    refs: ['boards'],
  },
  members: {
    label: 'Members', title: 'name', create: 'Create member',
    columns: [['email', 'Email'], ['primary_group', 'Primary group'], ['posts', 'Posts']],
    fields: [
      { key: 'username', label: 'Username', required: true },
      { key: 'name', label: 'Display name' },
      { key: 'email', label: 'Email', type: 'email', required: true },
      { key: 'password', label: 'Password', type: 'password', requiredOnCreate: true },
      { key: 'primary_group', label: 'Primary group', options: 'primaryGroups', default: 0 },
      { key: 'additional_groups', label: 'Additional groups', type: 'multi', options: 'memberGroups', default: [] },
    ],
    refs: ['groups'],
  },
  groups: {
    label: 'Groups', title: 'name', create: 'Create group',
    columns: [['type', 'Type'], ['min_posts', 'Post threshold'], ['hidden', 'Visibility']],
    fields: [
      name, description,
      { key: 'type', label: 'Type', options: 'groupTypes', default: 0 },
      { key: 'min_posts', label: 'Post threshold (−1 for none)', type: 'number', min: -1, default: -1 },
      { key: 'max_messages', label: 'Personal message limit', type: 'number', min: 0, default: 0 },
      { key: 'hidden', label: 'Hide group', type: 'checkbox', default: false, startsRow: true },
      { key: 'tfa_required', label: 'Require two-factor authentication', type: 'checkbox', default: false },
    ],
  },
}
